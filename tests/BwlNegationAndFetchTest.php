<?php

namespace Shirahcan\QaKit\Tests;

use PHPUnit\Framework\TestCase;
use Shirahcan\QaKit\Bwl\Bwl;
use Shirahcan\QaKit\Bwl\BwlAnalyzer;
use Shirahcan\QaKit\Bwl\BwlParser;

/** v0.39.0 (owner 2026-12-06): one negation for every check (`expect not <check>`), and `expect fetch <name>`. */
class BwlNegationAndFetchTest extends TestCase
{
    public function test_says_reads_a_value_the_walks_named_fetch_saved(): void
    {
        $p = new \Shirahcan\QaKit\Bwl\BwlParser;
        $this->assertSame('saved:reply', $p->parse('expect says "explains it" from saved:reply')->steps[0]->args['from']);
        $this->assertSame('saved:reply', $p->parse('expect says "explains it" from "saved:reply"')->steps[0]->args['from']);
        $this->assertStringContainsString('saved:<name>', $p->parse('expect says "explains it" from saved:')->problems[0]->message);
    }

    /** Every kind, positive and negated, parses to the same args with negated set only on the second. */
    public function test_every_kind_negates_the_same_way(): void
    {
        $lines = [
            'text "Paid in full"', 'text "Paid" in "Payments"', 'says "the case is paid"', 'link_to "/admin/cases/1"',
            'field textbox "Name" = "Ada"', 'visible button "Save"', 'disabled button "Save"', 'enabled button "Save"',
            'toast "Saved"', 'request POST /x -> 200', 'response data.ok = "1"', 'console_errors',
            'email to=a@qa.portify.test template=x', 'notification to=admins event=paid', 'fetch paid_payment case={case}',
        ];
        $p = new BwlParser;
        foreach ($lines as $line) {
            $pos = $p->parse("save case = 1\nexpect {$line}");
            $neg = $p->parse("save case = 1\nexpect not {$line}");
            $this->assertSame([], $pos->problems, $line);
            $this->assertSame([], $neg->problems, "not {$line}");
            $this->assertArrayNotHasKey('negated', $pos->steps[1]->args, $line);
            $this->assertTrue($neg->steps[1]->args['negated'], "not {$line}");
            $this->assertSame($pos->steps[1]->args, array_diff_key($neg->steps[1]->args, ['negated' => 1]), $line);
        }
    }

    public function test_not_not_and_not_no_are_refused_naming_the_fix(): void
    {
        $p = new BwlParser;
        $this->assertStringContainsString('cancels itself', $p->parse('expect not not text "x"')->problems[0]->message);
        $this->assertStringContainsString('write expect not text', $p->parse('expect not no_text "x"')->problems[0]->message);
        $this->assertSame([], $p->parse('expect text "not here"')->problems, 'a quoted not is words, never the negation');
    }

    public function test_the_old_no_forms_still_parse_until_every_walk_is_converted(): void
    {
        $s = (new BwlParser)->parse("expect no_text \"x\"\nexpect no_console_errors");
        $this->assertSame([], $s->problems);
        $this->assertSame('no_text', $s->steps[0]->args['what']);
    }

    public function test_expect_fetch_names_its_fetcher_and_reads_saved_values(): void
    {
        $a = new BwlAnalyzer;
        $s = $a->check("expect fetch paid_payment case={case}", ['case']);
        $this->assertSame([], $s->problems);
        $this->assertSame(['what' => 'fetch', 'name' => 'paid_payment', 'params' => ['case' => '{case}']], $s->steps[0]->args);
        $this->assertFalse($a->check('expect fetch')->ok(), 'a fetch check needs a name');
        $this->assertContains('fetch', Bwl::SILENT_EXPECTS, 'a server check runs in a silent part');
    }
}
