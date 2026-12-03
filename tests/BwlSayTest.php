<?php

namespace Shirahcan\QaKit\Tests;

use PHPUnit\Framework\TestCase;
use Shirahcan\QaKit\Bwl\BwlParser;
use Shirahcan\QaKit\Bwl\BwlSpec;

/** `say` (walkthrough demos, 2026-12-03): a caption, an optional detail, an optional element to highlight. */
class BwlSayTest extends TestCase
{
    public function test_a_caption_alone(): void
    {
        $s = (new BwlParser)->parse('say "The client pays by card"');
        $this->assertSame([], $s->problems);
        $this->assertSame('say', $s->steps[0]->verb);
        $this->assertSame(['caption' => 'The client pays by card', 'detail' => null, 'target' => null], $s->steps[0]->args);
    }

    public function test_a_caption_with_a_detail_and_a_target(): void
    {
        $s = (new BwlParser)->parse('say "The client pays by card" detail "Payment runs on the hosted page." on button "Pay now"');
        $this->assertSame([], $s->problems);
        $this->assertSame(['caption' => 'The client pays by card', 'detail' => 'Payment runs on the hosted page.', 'target' => ['button', 'Pay now']], $s->steps[0]->args);
    }

    public function test_a_target_without_a_detail(): void
    {
        $s = (new BwlParser)->parse('say "Here is the agreement" on heading "Service agreement"');
        $this->assertSame(['caption' => 'Here is the agreement', 'detail' => null, 'target' => ['heading', 'Service agreement']], $s->steps[0]->args);
    }

    public function test_a_missing_caption_is_a_located_problem(): void
    {
        $s = (new BwlParser)->parse("goto /x\nsay");
        $this->assertSame(2, $s->problems[0]->line);
        $this->assertStringContainsString('caption', $s->problems[0]->message);
    }

    public function test_the_spec_teaches_it(): void
    {
        $this->assertStringContainsString('say "<caption>"', BwlSpec::text());
    }

    public function test_the_analyzer_checks_the_words(): void
    {
        $a = new \Shirahcan\QaKit\Bwl\BwlAnalyzer;
        $empty = $a->check('say ""');
        $this->assertFalse($empty->ok(), 'an empty caption blocks the walk');

        $long = $a->check('say "'.str_repeat('a', 81).'" detail "'.str_repeat('b', 401).'"');
        $this->assertTrue($long->ok(), 'length is a warning, never a block');
        $this->assertSame(['warning', 'warning'], array_map(fn ($p) => $p->severity, $long->problems));

        $this->assertSame([], $a->check('say "The client pays by card" detail "On the hosted page."')->problems);
    }
}
