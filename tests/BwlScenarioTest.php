<?php

namespace Shirahcan\QaKit\Tests;

use PHPUnit\Framework\TestCase;
use Shirahcan\QaKit\Bwl\BwlAnalyzer;
use Shirahcan\QaKit\Bwl\BwlParser;
use Shirahcan\QaKit\Bwl\BwlSpec;

/** `scenario` (walkthrough demos, 2026-12-03): one demo shows several variants of a flow, each a named part. */
class BwlScenarioTest extends TestCase
{
    public function test_a_named_scenario_with_a_detail(): void
    {
        $s = (new BwlParser)->parse("scenario \"Paying in instalments\" detail \"The client spreads the fee over three payments.\"\nsay \"The client opens the payment step\"");
        $this->assertSame([], $s->problems);
        $this->assertSame(['scenario', 'say'], array_map(fn ($x) => $x->verb, $s->steps));
        $this->assertSame(['name' => 'Paying in instalments', 'detail' => 'The client spreads the fee over three payments.'], $s->steps[0]->args);
    }

    public function test_the_analyzer_and_the_spec(): void
    {
        $a = new BwlAnalyzer;
        $this->assertFalse($a->check('scenario ""')->ok(), 'a scenario needs a name');
        $this->assertTrue($a->check('scenario "'.str_repeat('a', 61).'"')->ok(), 'a long name only warns');
        $this->assertSame([], $a->check('scenario "A sponsor pays"')->problems);
        $this->assertStringContainsString('scenario "<name>"', BwlSpec::text());
    }
}
