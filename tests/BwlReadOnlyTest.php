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
