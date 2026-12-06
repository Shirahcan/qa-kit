<?php

namespace Shirahcan\QaKit\Tests;

use PHPUnit\Framework\TestCase;
use Shirahcan\QaKit\Bwl\BwlAnalyzer;
use Shirahcan\QaKit\Bwl\BwlParser;

/**
 * 2026-12-04 (owner): another party's part in a demo. A silent part (silently as ... end silently) makes requests as
 * that person off screen, so no new op is crafted per action; as {case}.party, show email and reload show the result.
 */
class BwlPartyActionsTest extends TestCase
{
    /** @return list<string> */
    private function problems(string $src): array
    {
        return array_map(fn ($p) => $p->message, array_filter((new BwlAnalyzer)->check($src, ['case', 'admin'])->problems, fn ($p) => $p->severity === 'error'));
    }

    public function test_a_silent_part_parses(): void
    {
        $s = (new BwlParser)->parse("silently as {admin}\ncall POST /api/v1/admin/instalment-requests/{request}/approve note=ok\nend silently");
        $this->assertSame([], $s->problems);
        $this->assertSame(['person' => '{admin}'], $s->steps[0]->args);
        $this->assertSame(['what' => 'silently'], $s->steps[2]->args);
    }

    public function test_a_closed_silent_part_with_requests_and_checks_is_valid(): void
    {
        $this->assertSame([], $this->problems(implode("\n", [
            'silently as {case}.consultant',
            'say "The consultant accepts the case"',
            'call POST /api/v1/consultant/cases/{case}/accept',
            'expect response data.status = accepted',
            'expect email to={case}.client template=case-accepted',
            'end silently',
            'reload',
        ])));
    }

    public function test_an_unclosed_silent_part_makes_the_walk_invalid(): void
    {
        $p = $this->problems("silently as {admin}\ncall POST /api/v1/x");
        $this->assertCount(1, $p);
        $this->assertStringContainsString('never closed', $p[0]);
    }

    public function test_end_without_a_start_and_nesting_are_refused(): void
    {
        $this->assertNotSame([], $this->problems('end silently'));
        $this->assertNotSame([], $this->problems("silently as {admin}\nsilently as {case}.client\nend silently"));
    }

    public function test_screen_steps_cannot_run_silently(): void
    {
        $p = $this->problems("silently as {admin}\nclick button \"Approve\"\nend silently");
        $this->assertCount(1, $p);
        $this->assertStringContainsString('cannot run in a silent part', $p[0]);
        // It names only forms the parser accepts (2026-12-06: it still named "record" and "no_email").
        $this->assertStringContainsString('expect response / request / fetch / email / notification / says', $p[0]);
        $this->assertStringNotContainsString('record', $p[0]);
        $this->assertStringNotContainsString('no_email', $p[0]);
    }

    public function test_only_end_silently_ends(): void
    {
        $this->assertNotSame([], (new BwlParser)->parse('end scenario')->problems);
        $this->assertNotSame([], (new BwlParser)->parse('silently {admin}')->problems);
    }

    public function test_a_party_of_a_saved_case_names_someone(): void
    {
        $this->assertSame([], $this->problems('as {case}.consultant'));
        $this->assertNotSame([], $this->problems('as {case}.landlord'));
    }

    public function test_show_email_and_reload(): void
    {
        $s = (new BwlParser)->parse("reload\nshow email to={case}.client template=instalment-request-approved");
        $this->assertSame([], $s->problems);
        $this->assertSame('tab', $s->steps[0]->engine());
        $this->assertSame(['what' => 'email', 'params' => ['to' => '{case}.client', 'template' => 'instalment-request-approved']], $s->steps[1]->args);
        $this->assertNotSame([], $this->problems('show email to={case}.client'));
    }
}
