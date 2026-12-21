<?php

namespace Shirahcan\QaKit\Tests;

use PHPUnit\Framework\TestCase;
use Shirahcan\QaKit\Bwl\BwlAnalyzer;
use Shirahcan\QaKit\Bwl\BwlParser;
use Shirahcan\QaKit\Bwl\BwlSpec;

/** The read verbs and the read-only rule (v0.16.0, Porter work sessions): Porter reads a page without changing it. */
class BwlReadOnlyTest extends TestCase
{
    public function test_the_read_verbs_parse(): void
    {
        $s = (new BwlParser)->parse(<<<'BWL'
as {client}
goto /client/cases/{case}
wait_for heading "Your case"
look
look in "Next steps"
look in dialog "Book your first call"
watch click button "Book"
console
BWL);

        $this->assertSame([], $s->problems);
        $this->assertSame(['as', 'goto', 'wait_for', 'look', 'look', 'look', 'watch', 'console'], array_map(fn ($x) => $x->verb, $s->steps));
        $this->assertSame([], $s->steps[3]->args);
        $this->assertSame(['within' => 'Next steps'], $s->steps[4]->args);
        $this->assertSame(['within_target' => ['dialog', 'Book your first call']], $s->steps[5]->args);
        $this->assertSame(['action' => 'click', 'target' => ['button', 'Book']], $s->steps[6]->args);
        $this->assertSame('tab', $s->steps[6]->engine());
    }

    /** v0.43.0 (plan walk-sync-journal 06): a walk waits for a live push by its name, never for a timer. */
    public function test_wait_for_an_event_parses_with_or_without_its_channel(): void
    {
        $s = (new BwlParser)->parse(<<<'BWL'
wait_for event "message.sent"
wait_for event "status.changed" on "private-case.{case}"
wait_for text "under review"
BWL);

        $this->assertSame([], $s->problems);
        $this->assertSame(['event' => 'message.sent'], $s->steps[0]->args);
        $this->assertSame(['event' => 'status.changed', 'channel' => 'private-case.{case}'], $s->steps[1]->args);
        $this->assertSame(['target' => ['text', 'under review']], $s->steps[2]->args);
        $this->assertSame('tab', $s->steps[0]->engine());
    }

    public function test_wait_for_an_event_needs_its_name_in_quotes(): void
    {
        $s = (new BwlParser)->parse('wait_for event message.sent');
        $this->assertStringContainsString('the event name in quotes', $s->problems[0]->message);
    }

    public function test_wait_for_a_delay_parses_with_its_reason(): void
    {
        $s = (new BwlParser)->parse(<<<'BWL'
wait_for delay 90s because "the code expires after 60 seconds"
wait_for delay 2m because "the lockout lasts a minute"
BWL);

        $this->assertSame([], $s->problems);
        $this->assertSame(['delay_ms' => 90_000, 'because' => 'the code expires after 60 seconds'], $s->steps[0]->args);
        $this->assertSame(['delay_ms' => 120_000, 'because' => 'the lockout lasts a minute'], $s->steps[1]->args);
        $this->assertSame('tab', $s->steps[0]->engine());
    }

    public function test_a_delay_without_a_reason_or_out_of_range_is_refused(): void
    {
        $p = new BwlParser;
        $this->assertStringContainsString('says why time must pass', $p->parse('wait_for delay 30s')->problems[0]->message);
        $this->assertStringContainsString('1 second to 10 minutes', $p->parse('wait_for delay 11m because "x"')->problems[0]->message);
        $this->assertStringContainsString('Missing how long', $p->parse('wait_for delay "30s" because "x"')->problems[0]->message);
    }

    /** v0.75.0 (owner 2026-12-21): a wait for what a queued job brings carries its own bound. */
    public function test_a_wait_can_carry_its_own_bound(): void
    {
        $s = (new BwlParser)->parse(<<<'BWL'
wait_for button "Write it again" within=2m
wait_for event "draft.ready" on "private-post.{post}" within=90s
wait_for text "Done"
BWL);

        $this->assertSame([], $s->problems);
        $this->assertSame(['target' => ['button', 'Write it again'], 'within_ms' => 120_000], $s->steps[0]->args);
        $this->assertSame(['event' => 'draft.ready', 'channel' => 'private-post.{post}', 'within_ms' => 90_000], $s->steps[1]->args);
        $this->assertSame(['target' => ['text', 'Done']], $s->steps[2]->args);

        $p = new BwlParser;
        $this->assertStringContainsString('1 second to 10 minutes', $p->parse('wait_for text "x" within=11m')->problems[0]->message);
        $this->assertStringContainsString('is not a length', $p->parse('wait_for text "x" within=soon')->problems[0]->message);
    }

    public function test_only_a_click_can_be_watched(): void
    {
        $s = (new BwlParser)->parse('watch type textbox "Name" = "x"');
        $this->assertStringContainsString('Only a click can be watched', $s->problems[0]->message);
    }

    public function test_a_read_script_is_clean_and_a_click_is_a_problem(): void
    {
        $a = new BwlAnalyzer;
        $read = (new BwlParser)->parse("as {client}\ngoto /client/cases/{case}\nlook\nconsole");
        $this->assertSame([], $a->readOnlyProblems($read));

        $write = (new BwlParser)->parse("as {client}\ngoto /client/cases/{case}\nclick button \"Book\"\nserver make create_test_case as=case");
        $problems = $a->readOnlyProblems($write);
        $this->assertSame([3, 4], array_map(fn ($p) => $p->line, $problems));
        $this->assertStringContainsString('"click" can change something', $problems[0]->message);
        $this->assertStringContainsString('look', $problems[0]->message);
    }

    public function test_the_writer_is_taught_the_read_verbs(): void
    {
        $text = BwlSpec::text();
        foreach (['look [in', 'watch click', '- console:'] as $form) {
            $this->assertStringContainsString($form, $text);
        }
    }
}
