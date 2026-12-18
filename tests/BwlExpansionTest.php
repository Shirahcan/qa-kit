<?php

namespace Shirahcan\QaKit\Tests;

use PHPUnit\Framework\TestCase;
use Shirahcan\QaKit\Bwl\AuditRubric;
use Shirahcan\QaKit\Bwl\BwlAnalyzer;
use Shirahcan\QaKit\Bwl\BwlLoop;
use Shirahcan\QaKit\Bwl\BwlParser;
use Shirahcan\QaKit\Bwl\BwlSpec;
use Shirahcan\QaKit\Bwl\GuidedChecklist;

/** v0.51.0 (plan bwl-expansion-2026-12-08): money, reach, containment, accessibility, utilities and the playful steps. */
class BwlExpansionTest extends TestCase
{
    /** @return array<string, mixed> the one step's args */
    private function args(string $line): array
    {
        $script = (new BwlParser)->parse($line);
        $this->assertTrue($script->ok(), $line.': '.json_encode($script->toArray()['problems']));

        return $script->steps[0]->args;
    }

    private function refused(string $line): string
    {
        $script = (new BwlParser)->parse($line);
        $this->assertFalse($script->ok(), "{$line} should be refused");

        return $script->problems[0]->message;
    }

    /** @return list<string> the analyzer's messages */
    private function analyzed(string $source, array $given = ['case']): array
    {
        return array_map(fn ($p) => $p->message, (new BwlAnalyzer)->check($source, $given)->problems);
    }

    public function test_the_new_checks_parse_into_what_the_engines_read(): void
    {
        $this->assertSame(['what' => 'money', 'label' => 'Total due', 'value' => 'CA$625.00', 'within' => 'Summary'],
            $this->args('expect money "Total due" = "CA$625.00" in "Summary"'));
        $this->assertSame(['what' => 'paid', 'params' => ['case' => '{case}', 'amount' => '625.00', 'government' => '0']],
            $this->args('expect paid case={case} amount=625.00 government=0'));
        $this->assertSame(['what' => 'contained'], $this->args('expect contained'));
        $this->assertSame(['what' => 'reachable', 'target' => ['button', 'Save'], 'within_target' => ['dialog', 'Edit payment']],
            $this->args('expect reachable button "Save" in dialog "Edit payment"'));
        $this->assertSame(['what' => 'a11y'], $this->args('expect a11y'));
        $this->assertSame(['what' => 'focus', 'target' => ['textbox', 'Amount']], $this->args('expect focus textbox "Amount"'));
        $this->assertSame(['what' => 'count', 'role' => 'row', 'count' => '3', 'within' => 'Instalments'],
            $this->args('expect count row = 3 in "Instalments"'));
        $this->assertSame(['what' => 'count', 'role' => 'button', 'name' => 'Remove', 'count' => '{n}'],
            $this->args('expect count button "Remove" = {n}'));
        $this->assertSame(['what' => 'order', 'first' => 'First instalment', 'second' => 'Second instalment'],
            $this->args('expect order "First instalment" before "Second instalment"'));
        $this->assertSame(['what' => 'knowledge', 'slug' => 'client.no_booking_times_open', 'params' => ['for' => 'client']],
            $this->args('expect knowledge client.no_booking_times_open for=client'));
        $this->assertSame(['what' => 'page_healthy'], $this->args('expect page_healthy'));
        $this->assertSame(['what' => 'first_person', 'within_target' => ['region', 'Porter']], $this->args('expect first_person in region "Porter"'));
        $this->assertSame(['what' => 'quick', 'seconds' => 2], $this->args('expect quick 2s'));
        $this->assertSame(['what' => 'stable'], $this->args('expect stable'));
        // v0.58.0 (Portify plan porter-runs-page-checks): the page showed it was loading while it waited for its data.
        $this->assertSame(['what' => 'loading'], $this->args('expect loading'));
        $this->assertSame(['what' => 'loading', 'negated' => true], $this->args('expect not loading'));
        // v0.59.0: a click inside one container (a case's Messages tab, never the sidebar's Messages link).
        $this->assertSame(['target' => ['link', 'Messages'], 'within_target' => ['region', 'Case sections']],
            $this->args('click link "Messages" in region "Case sections"'));
        $this->assertSame(['target' => ['button', 'Send']], $this->args('click button "Send"'));
        $this->assertSame(['what' => 'request', 'method' => 'POST', 'path' => '/pay', 'status' => 200, 'times' => 1],
            $this->args('expect request POST /pay -> 200 times=1'));
    }

    public function test_one_negation_reaches_the_new_checks_except_containment(): void
    {
        $this->assertSame(['what' => 'reachable', 'negated' => true, 'target' => ['button', 'Save']], $this->args('expect not reachable button "Save"'));
        $this->assertTrue($this->args('expect not money "Discount" = "0.00"')['negated']);
        $this->assertStringContainsString('real person', $this->refused('expect not contained'));
    }

    public function test_broken_forms_say_the_right_form(): void
    {
        $this->assertStringContainsString('1 to 60 seconds', $this->refused('expect quick 90s'));
        $this->assertStringContainsString('before', $this->refused('expect order "a" after "b"'));
        $this->assertStringContainsString('not a count', $this->refused('expect count row = many'));
        $this->assertStringContainsString('not something a page shows', $this->refused('expect count widget = 2'));
        $this->assertStringContainsString('not a count such as times=1', $this->refused('expect request POST /pay -> 200 times=x'));
        $this->assertStringContainsString('1 to 30 seconds', $this->refused('network slow 90s'));
        $this->assertStringContainsString('not a network', $this->refused('network flaky'));
        $this->assertStringContainsString('1 to 10', $this->refused('chaos n=50'));
    }

    public function test_the_new_actions_parse(): void
    {
        $this->assertSame(['twice' => true, 'target' => ['button', 'Send code']], $this->args('click twice button "Send code"'));
        $this->assertSame(['target' => ['button', 'Send code']], $this->args('click button "Send code"'));
        // v0.69.0 (owner 2026-12-18): a real double-click, never mixed with the impatient double press.
        $this->assertSame(['double' => true, 'target' => ['text', 'You found a skilled worker']], $this->args('click double text "You found a skilled worker"'));
        $this->assertStringContainsString('not both', $this->refused('click twice double button "Pay now"'));
        $this->assertStringContainsString('not both', $this->refused('click double twice button "Pay now"'));
        $this->assertSame(['target' => ['textbox', 'Search'], 'value' => 'maria', 'slowly' => true], $this->args('type textbox "Search" = "maria" slowly'));
        $this->assertSame([], $this->args('back'));
        $this->assertSame(['n' => 3], $this->args('chaos'));
        $this->assertSame(['n' => 5], $this->args('chaos n=5'));
        $this->assertSame(['mode' => 'slow', 'ms' => 3000], $this->args('network slow 3s'));
        $this->assertSame(['mode' => 'offline'], $this->args('network offline'));
        $this->assertSame(['mode' => 'normal'], $this->args('network normal'));
        $this->assertSame(['name' => 'total', 'amount' => 'Total due', 'within_target' => ['region', 'Summary']],
            $this->args('save total = amount "Total due" in region "Summary"'));
        // Plain words that merely start with "amount" stay a plain save.
        $this->assertSame(['name' => 'note', 'value' => 'amount owing'], $this->args('save note = amount owing'));
    }

    public function test_a_saved_amount_and_the_new_actions_run_in_the_tab(): void
    {
        $steps = (new BwlParser)->parse("save total = amount \"Total due\"\nsave n = 3\nback\nchaos\nnetwork offline")->toArray()['steps'];
        $this->assertSame(['tab', 'both', 'tab', 'tab', 'tab'], array_column($steps, 'engine'));
    }

    public function test_a_written_list_loops_over_its_words(): void
    {
        $source = "for each role in [client, consultant]\nas {case}.{role}\nexpect text \"Hello {role}\"\nend each";
        $this->assertSame([], $this->analyzed($source));
        $steps = (new BwlParser)->parse($source)->toArray()['steps'];
        $this->assertSame(['client', 'consultant'], $steps[0]['args']['values']);

        $out = BwlLoop::expand($steps, 0, []);
        $this->assertSame(2, $out['items']);
        $this->assertSame('{case}.client', $out['steps'][1]['args']['person']);
        $this->assertSame('Hello client', $out['steps'][2]['args']['words']);
        $this->assertSame('{case}.consultant', $out['steps'][3]['args']['person']);
        $this->assertSame('Hello consultant', $out['steps'][4]['args']['words']);
        $this->assertSame(['list' => '[client, consultant]', 'index' => 1, 'of' => 2], $out['steps'][4]['loop'][0]);
        $this->assertCount(5, $out['steps']);
    }

    public function test_a_written_list_refuses_what_it_cannot_hold(): void
    {
        $this->assertStringContainsString('Close the written list', $this->refused('for each x in [a, b'));
        $this->assertStringContainsString('empty value', $this->refused('for each x in [a, , b]'));
        $this->assertStringContainsString('at most 20', $this->refused('for each x in ['.implode(', ', range(1, 21)).']'));
    }

    public function test_the_clock_moves_to_a_moment(): void
    {
        $this->assertSame([], $this->analyzed('server clock to=2026-12-24'));
        $this->assertSame([], $this->analyzed('server clock to=2026-12-24T09:00 zone=America/Toronto'));
        $this->assertStringContainsString('never both', $this->analyzed('server clock to=2026-12-24 by=3d')[0]);
        $this->assertStringContainsString('not a moment', $this->analyzed('server clock to=tomorrow')[0]);
        $this->assertStringContainsString('not a time zone', $this->analyzed('server clock to=2026-12-24 zone=Mars/Base')[0]);
    }

    public function test_the_analyzer_reads_payments_help_entries_and_amounts(): void
    {
        $this->assertSame([], $this->analyzed('expect paid case={case} amount=625.00 professional=625 government=0 discount=208.33 currency=CAD'));
        $this->assertStringContainsString('at least one figure', $this->analyzed('expect paid case={case}')[0]);
        $this->assertStringContainsString('not an amount', $this->analyzed('expect paid case={case} amount=lots')[0]);
        $this->assertStringContainsString('not part of expect paid', $this->analyzed('expect paid case={case} amount=1 tip=2')[0]);
        $this->assertStringContainsString('whose payment', $this->analyzed('expect paid amount=1')[0]);
        $this->assertStringContainsString('not an audience', $this->analyzed('expect knowledge x for=robots')[0]);
        $this->assertSame([], $this->analyzed('expect money "Total" = "CA$1,234.50"'));
        $this->assertSame([], $this->analyzed('expect money "Discount" = "-$25.00"'));
        $this->assertSame([], $this->analyzed('expect money "Total" = "625 CAD"'));
        $this->assertStringContainsString('not an amount', $this->analyzed('expect money "Total" = "free"')[0]);
    }

    public function test_a_silent_part_may_check_payments_mail_and_help(): void
    {
        $this->assertSame([], $this->analyzed("silently as {case}.client\nexpect paid case={case} amount=1\nexpect contained\nexpect knowledge x\nend silently"));
    }

    public function test_the_tester_reads_the_new_steps_in_plain_words(): void
    {
        $steps = (new BwlParser)->parse(implode("\n", [
            'click twice button "Pay now"',
            'type textbox "Search" = "maria" slowly',
            'back',
            'chaos',
            'network offline',
            'save total = amount "Total due"',
            'expect money "Total due" = "625.00"',
            'expect reachable button "Save"',
            'expect page_healthy',
            'expect paid case={case} amount=1',
            'expect contained',
            'expect knowledge x',
        ]))->toArray()['steps'];
        $lines = array_column(GuidedChecklist::build($steps, 0)['items'][0]['lines'], 'text');
        $this->assertSame([
            "Press \u{201C}Pay now\u{201D} twice, quickly",
            "Type \u{201C}maria\u{201D} in \u{201C}Search\u{201D}, one key at a time",
            "Press the browser\u{2019}s Back button",
            'Fidget: scroll up and down, press Escape and Tab a few times (click nothing)',
            'Go offline: DevTools (F12), Network, set throttling to Offline',
            "Note the amount beside \u{201C}Total due\u{201D}",
            "\u{201C}Total due\u{201D} shows \u{201C}625.00\u{201D}",
            "You can scroll to \u{201C}Save\u{201D} and press it (try a short window)",
            'No error screen, and no errors in the browser console (F12, Console)',
        ], $lines);
    }

    public function test_the_writer_and_the_judge_both_learn_the_new_steps(): void
    {
        $spec = BwlSpec::text();
        foreach (['expect money', 'expect paid', 'expect contained', 'expect reachable', 'expect a11y', 'expect focus', 'expect count',
            'expect order', 'expect knowledge', 'expect page_healthy', 'expect first_person', 'expect quick', 'expect stable',
            'click [twice | double]', 'click double', '[slowly]', 'back', 'chaos', 'network slow', 'times=<N>', 'to=2026-12-24', 'in [<a>, <b>, ...]', 'amount "<label>"'] as $form) {
            $this->assertStringContainsString($form, $spec, "the writer is taught {$form}");
        }
        $rubric = AuditRubric::walk();
        foreach (['expect contained', 'expect page_healthy', 'chaos', 'expect money', 'expect paid', 'expect reachable', 'click twice', 'click double'] as $form) {
            $this->assertStringContainsString($form, $rubric, "the judge is taught {$form}");
        }
    }
}
