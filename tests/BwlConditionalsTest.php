<?php

namespace Shirahcan\QaKit\Tests;

use Shirahcan\QaKit\Bwl\BwlAnalyzer;
use Shirahcan\QaKit\Bwl\BwlBlocks;
use Shirahcan\QaKit\Models\QaUnit;
use Shirahcan\QaKit\Models\QaWalk;
use Shirahcan\QaKit\Models\QaWalkStep;

/** v0.60.0 (owner 2026-12-15): `if <expect body> ... [else ...] end if`, and the cursor taking the right branch. */
class BwlConditionalsTest extends RegisterTestCase
{
    private const MENU = <<<'BWL'
        as maria@example.com
        if not visible menuitem "Preview"
          click button "Actions for IMM 5257"
        else
          say "The menu is already open"
        end if
        click menuitem "Preview"
        BWL;

    private function walk(string $bwl): QaWalk
    {
        $unit = QaUnit::create(['key' => 'behaviour:f#c', 'parent_key' => 'behaviour:f', 'level' => 'atomic', 'kind' => QaUnit::KIND_BEHAVIOUR,
            'source' => 'behaviour', 'title' => 'C', 'fingerprint' => 'fp1']);

        $walk = QaWalk::begin($unit, (new BwlAnalyzer)->check($bwl), QaWalk::ENGINE_TAB, 'admin-1');
        $walk->start();

        return $walk;
    }

    public function test_if_parses_as_its_expect_and_runs_where_its_check_runs(): void
    {
        $s = (new BwlAnalyzer)->check(self::MENU);
        $this->assertSame([], $s->problems);
        $if = $s->steps[1]->toArray();
        $this->assertSame('if', $if['verb']);
        $this->assertSame('visible', $if['args']['what']);
        $this->assertTrue((bool) ($if['args']['negated'] ?? false));
        $this->assertSame('tab', $if['engine'], 'a page check runs in the tab');
        $this->assertSame('server', $s->steps[3]->toArray()['engine'], 'else is the server\'s');
        $this->assertSame(['what' => 'if'], $s->steps[5]->args);

        $fetch = (new BwlAnalyzer)->check("server make case package=x as=case\nif fetch invoice case={case}\nsay \"x\"\nend if");
        $this->assertSame([], $fetch->problems);
        $this->assertSame('server', $fetch->steps[1]->toArray()['engine'], 'a fetch check runs on the server');

        $value = (new BwlAnalyzer)->check("save n = 2\nif value {= n > 1 }\nsay \"big\"\nend if");
        $this->assertSame([], $value->problems);
        $this->assertSame('if', $value->steps[1]->verb);
    }

    public function test_porters_writer_is_taught_the_conditional(): void
    {
        $spec = \Shirahcan\QaKit\Bwl\BwlSpec::text();
        $this->assertStringContainsString('if [not] <what>', $spec);
        $this->assertStringContainsString('end if', $spec);
        $this->assertStringContainsString('Never use it to step around something that should be there', $spec);
    }

    public function test_the_analyzer_refuses_broken_blocks(): void
    {
        $a = new BwlAnalyzer;
        $this->assertStringContainsString('never closed', $a->check("if text \"x\"\nsay \"y\"")->problems[0]->message);
        $this->assertStringContainsString('else with no if', $a->check("else\nsay \"y\"")->problems[0]->message);
        $this->assertStringContainsString('end if with no if', $a->check('end if')->problems[0]->message);
        $this->assertStringContainsString('already has an else', $a->check("if text \"x\"\nelse\nelse\nend if")->problems[0]->message);
        $this->assertFalse($a->check("save xs = a\nfor each x in [a, b]\nif text \"x\"\nend each\nend if")->ok(), 'an if and a loop may not cross');
        $this->assertSame([], $a->check("if text \"a\"\nif text \"b\"\nsay \"both\"\nend if\nend if")->problems, 'ifs nest');
    }

    public function test_blocks_find_their_else_and_end(): void
    {
        $steps = array_map(fn ($s) => $s->toArray(), (new BwlAnalyzer)->check(self::MENU)->steps);
        $this->assertSame([3, 5], BwlBlocks::branches($steps, 1));
        $this->assertSame(4, BwlBlocks::whenFalse($steps, 1));
        $this->assertSame(6, BwlBlocks::afterElse($steps, 3));
    }

    public function test_a_true_if_runs_its_block_and_passes_over_the_else(): void
    {
        $walk = $this->walk(self::MENU);
        $walk->record(0, QaWalkStep::PASSED);
        $walk->record(1, QaWalkStep::PASSED, ['condition' => true]);
        $this->assertSame(2, $walk->cursor);
        $walk->record(2, QaWalkStep::PASSED);
        $walk->record(3, QaWalkStep::PASSED);
        $this->assertSame(6, $walk->cursor, 'the else and its steps are passed over to after end if');
        $this->assertSame(QaWalkStep::SKIPPED, QaWalkStep::where('walk_id', $walk->id)->where('idx', 4)->value('status'));
    }

    public function test_a_false_if_goes_to_its_else_and_logs_the_block_as_skipped(): void
    {
        $walk = $this->walk(self::MENU);
        $walk->record(0, QaWalkStep::PASSED);
        $walk->record(1, QaWalkStep::PASSED, ['condition' => false]);
        $this->assertSame(4, $walk->cursor, 'straight to the step after else');
        $this->assertSame(QaWalkStep::SKIPPED, QaWalkStep::where('walk_id', $walk->id)->where('idx', 2)->value('status'));
        $walk->record(4, QaWalkStep::PASSED);
        $walk->record(5, QaWalkStep::PASSED);
        $walk->record(6, QaWalkStep::PASSED);
        $this->assertSame(QaWalk::PASSED, $walk->fresh()->status);
    }

    public function test_a_tester_card_reads_only_if_and_otherwise(): void
    {
        $steps = array_map(fn ($s) => $s->toArray(), (new BwlAnalyzer)->check(
            "as maria@example.com\nif not text \"Preview\"\nclick button \"Actions\"\nelse\nclick button \"Close\"\nend if"
        )->steps);
        $lines = \Shirahcan\QaKit\Bwl\GuidedChecklist::build($steps, 1)['items'][0]['lines'];
        $this->assertSame("Only if you do not see \u{201C}Preview\u{201D}, do these:", $lines[0]['text']);
        $this->assertSame('Otherwise, do these instead:', $lines[2]['text']);
        $this->assertCount(4, $lines, 'end if adds nothing to the card');
    }

    public function test_a_false_if_with_no_else_goes_past_end_if(): void
    {
        $walk = $this->walk("as maria@example.com\nif text \"Banner\"\nclick button \"Dismiss\"\nend if\nexpect text \"Done\"");
        $walk->record(0, QaWalkStep::PASSED);
        $walk->record(1, QaWalkStep::PASSED, ['condition' => false]);
        $this->assertSame(4, $walk->cursor);
    }
}
