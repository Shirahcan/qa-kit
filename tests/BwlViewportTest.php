<?php

namespace Shirahcan\QaKit\Tests;

use PHPUnit\Framework\TestCase;
use Shirahcan\QaKit\Bwl\AuditRubric;
use Shirahcan\QaKit\Bwl\BwlAnalyzer;
use Shirahcan\QaKit\Bwl\BwlParser;
use Shirahcan\QaKit\Bwl\BwlSpec;

/**
 * `[on xs,sm]` (v0.54.0, owner 2026-12-08: "is it feasible to tag steps to viewports e.g. viewport=xs,sm"): a step taken
 * only on those screen sizes, skipped on the rest. Taught to the writer and the judge in the same change.
 */
class BwlViewportTest extends TestCase
{
    public function test_a_tagged_step_carries_its_sizes_and_reads_as_usual(): void
    {
        $script = (new BwlAnalyzer)->check("click button \"Menu\" [on xs,sm]\nexpect text \"Hi\" [on lg]\nexpect value {= 1 == 1 } [on md]\ntype textbox \"A [x]\" = \"b\"", [], 'tab');
        $this->assertTrue($script->ok(), json_encode($script->toArray()['problems']));
        $steps = $script->toArray()['steps'];

        $this->assertSame(['button', 'Menu'], $steps[0]['args']['target']);
        $this->assertSame(['xs', 'sm'], $steps[0]['args']['viewports']);
        $this->assertSame('click button "Menu" [on xs,sm]', $steps[0]['raw'], 'The line is kept as written');
        $this->assertSame(['lg'], $steps[1]['args']['viewports']);
        $this->assertSame(['md'], $steps[2]['args']['viewports']);
        $this->assertArrayNotHasKey('viewports', $steps[3]['args'], 'A bracket inside a name is not a tag');
    }

    public function test_an_unknown_or_empty_size_is_refused_naming_the_sizes(): void
    {
        foreach (['click button "X" [on phone]', 'click button "X" [on ]'] as $line) {
            $problems = (new BwlAnalyzer)->check($line, [], 'tab')->toArray()['problems'];
            $this->assertNotEmpty($problems, $line);
            $this->assertStringContainsString('xs, sm, md, lg, xl', $problems[0]['message']);
        }
    }

    /** Owner 2026-12-08: "step 1. on phones/mobile: do ... | expect ...; on laptop/desktop: ...". */
    public function test_a_testers_checklist_says_which_screens_a_step_is_for(): void
    {
        $steps = (new BwlAnalyzer)->check("goto /client/messages\nclick button \"Menu\" [on xs,sm]\nclick button \"Messages\" [on lg,xl]\nexpect text \"Inbox\" [on md]\nclick button \"Send\"", [], 'tab')->toArray()['steps'];
        $lines = \Shirahcan\QaKit\Bwl\GuidedChecklist::build($steps, 0)['items'][0]['lines'];
        $texts = array_column($lines, 'text');

        $this->assertStringStartsWith('On phones: ', $texts[0]);
        $this->assertStringStartsWith('On laptops and desktops: ', $texts[1]);
        $this->assertStringStartsWith('On tablets: ', $texts[2]);
        $this->assertStringNotContainsString('On ', $texts[3], 'A step for every screen says nothing about screens');
        $this->assertSame(['xs', 'sm'], $lines[0]['viewports']);
        $this->assertSame('phones', $lines[0]['screens']);
        $this->assertSame('phones and tablets', \Shirahcan\QaKit\Bwl\GuidedChecklist::screens(['md', 'xs', 'sm']));
        $this->assertSame('large phones and laptops', \Shirahcan\QaKit\Bwl\GuidedChecklist::screens(['sm', 'lg']));
    }

    public function test_the_writer_and_the_judge_are_taught_it(): void
    {
        $this->assertStringContainsString('[on xs,sm]', BwlSpec::text());
        $this->assertStringContainsString('xl 1280 px and up', BwlSpec::text());
        $this->assertStringContainsString('[on xs,sm]', AuditRubric::walk());
        $this->assertSame(['xs', 'sm', 'md', 'lg', 'xl'], array_keys(BwlParser::VIEWPORTS));
    }
}
