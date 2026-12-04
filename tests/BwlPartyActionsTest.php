<?php

namespace Shirahcan\QaKit\Tests;

use PHPUnit\Framework\TestCase;
use Shirahcan\QaKit\Bwl\Bwl;
use Shirahcan\QaKit\Bwl\BwlAnalyzer;
use Shirahcan\QaKit\Bwl\BwlParser;
use Shirahcan\QaKit\Bwl\BwlSpec;

/** 2026-12-04: another party's part in a demo: server act, as {case}.party, show email, reload. */
class BwlPartyActionsTest extends TestCase
{
    protected function tearDown(): void
    {
        Bwl::useActions([]);
    }

    private function problems(string $src): array
    {
        return array_map(fn ($p) => $p->message, (new BwlAnalyzer)->check($src, ['case'])->problems);
    }

    public function test_server_act_parses_its_action_and_fields(): void
    {
        $s = (new BwlParser)->parse('server act approve_instalment_request case={case} save=admin');
        $this->assertSame([], $s->problems);
        $this->assertSame(['op' => 'act', 'params' => ['action' => 'approve_instalment_request', 'case' => '{case}', 'save' => 'admin']], $s->steps[0]->args);
    }

    public function test_an_action_the_product_does_not_have_is_named_with_the_ones_it_has(): void
    {
        Bwl::useActions(['approve_instalment_request' => 'An admin approves.', 'decline_instalment_request' => 'An admin declines.']);
        $p = $this->problems('server act approve_everything case={case}');
        $this->assertCount(1, $p);
        $this->assertStringContainsString('approve_instalment_request, decline_instalment_request', $p[0]);
    }

    public function test_act_needs_a_case_or_a_person(): void
    {
        $this->assertNotSame([], $this->problems('server act approve_instalment_request'));
        $this->assertSame([], $this->problems('server act approve_instalment_request case={case}'));
    }

    public function test_save_makes_the_actor_readable_later(): void
    {
        $this->assertSame([], $this->problems("server act approve_instalment_request case={case} save=admin\nas {admin}"));
        $this->assertNotSame([], $this->problems('as {admin}'));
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
        $this->assertSame([], $this->problems('show email to={case}.client template=x'));
        $this->assertNotSame([], $this->problems('show email to={case}.client'));
    }

    public function test_the_spec_lists_the_products_actions(): void
    {
        Bwl::useActions(['approve_instalment_request' => 'An admin approves the client\'s instalment request.']);
        $this->assertStringContainsString('- approve_instalment_request: An admin approves', BwlSpec::text());
    }
}
