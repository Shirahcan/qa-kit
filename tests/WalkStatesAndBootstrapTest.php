<?php

namespace Shirahcan\QaKit\Tests;

use PHPUnit\Framework\TestCase;
use Shirahcan\QaKit\Bwl\BwlAnalyzer;
use Shirahcan\QaKit\Bwl\BwlParser;
use Shirahcan\QaKit\Walk\Bootstrap\EntityCatalogue;
use Shirahcan\QaKit\Walk\Bootstrap\EntityDeclaration;
use Shirahcan\QaKit\Walk\WalkResourceMaker;
use Shirahcan\QaKit\Walk\WalkResourceRegistry;
use Shirahcan\QaKit\Walk\WalkResourceResult;
use Shirahcan\QaKit\Walk\WalkResourceRun;
use Shirahcan\QaKit\Walk\WalkResourceAdvancer;

/** v0.72.0 (plan walk-bootstrap-2026-12-18): named stages on make, `server advance`, and the entity catalogue. */
class WalkStatesAndBootstrapTest extends TestCase
{
    private function registry(): WalkResourceRegistry
    {
        $request = new class implements WalkResourceMaker, WalkResourceAdvancer
        {
            public function advanceOptions(): array
            {
                return ['reason' => ['type' => 'string', 'says' => 'why it was sent back']];
            }

            public function key(): string
            {
                return 'document_request';
            }

            public function describe(): array
            {
                return ['purpose' => 'Ask a client for a document.', 'when' => 'A walk needs a request.', 'when_not' => 'Never for a real client.',
                    'options' => ['case' => ['type' => 'string', 'required' => true, 'says' => 'the case'], 'reason' => ['type' => 'string', 'says' => 'why it was rejected']]];
            }

            public function states(): array
            {
                return ['sent' => 'The client has been asked.', 'uploaded' => 'The client sent a file.', 'rejected' => 'The consultant sent it back.'];
            }

            public function make(WalkResourceRun $run, array $options): WalkResourceResult
            {
                return new WalkResourceResult('r1');
            }

            public function advance(WalkResourceRun $run, string $ref, string $to, array $options): WalkResourceResult
            {
                return new WalkResourceResult($ref);
            }
        };

        return (new WalkResourceRegistry)->register($request);
    }

    public function test_advance_parses_as_plain_options(): void
    {
        $s = (new BwlParser)->parse('server advance what=document_request on={req} to=rejected reason="Blurry"');
        $this->assertSame([], $s->problems);
        $this->assertSame(['what' => 'document_request', 'on' => '{req}', 'to' => 'rejected', 'reason' => 'Blurry'], $s->steps[0]->args['params']);
    }

    public function test_the_analyzer_needs_what_to_and_a_saved_name(): void
    {
        $a = new BwlAnalyzer;
        $this->assertSame([], $a->check("server make document_request case={case} as=req\nserver advance what=document_request on={req} to=rejected", ['case'])->problems);
        $this->assertFalse($a->check('server advance what=document_request on={req}', ['req'])->ok(), 'to= is required');
        $this->assertFalse($a->check('server advance on={req} to=sent', ['req'])->ok(), 'what= is required');
        $this->assertStringContainsString('saved earlier', $a->check('server advance what=document_request on=42 to=sent')->problems[0]->message);
    }

    public function test_the_registry_checks_stages_and_its_own_options_and_teaches_them(): void
    {
        $r = $this->registry();
        $this->assertSame([], $r->validate('document_request', 'make', ['operation' => 'document_request', 'case' => '{c}', 'state' => 'rejected']));
        $this->assertStringContainsString('not a stage of document_request', $r->validate('document_request', 'make', ['case' => '{c}', 'state' => 'lost'])[0]);
        $ok = ['what' => 'document_request', 'on' => '{req}', 'to' => 'rejected', 'reason' => 'Blurry'];
        $this->assertSame([], $r->validate('document_request', 'advance', $ok));
        $this->assertStringContainsString('takes no option case', implode(' ', $r->validate('document_request', 'advance', $ok + ['case' => '{c}'])), 'advance has its OWN options, not make\'s');
        $this->assertStringContainsString('needs to=', implode(' ', $r->validate('document_request', 'advance', ['on' => '{req}'])));
        $this->assertStringContainsString('needs which one', implode(' ', $r->validate('document_request', 'advance', ['to' => 'sent'])));
        $this->assertStringContainsString('no resource to advance', $r->validate('case', 'advance', ['on' => '{c}', 'to' => 'x'])[0]);
        $this->assertSame([], $r->validate('document_request', 'make', ['case' => '{c}', 'state' => '{wanted}']), 'a stage read at run time is checked then');
        $this->assertSame(['sent', 'uploaded', 'rejected'], array_keys($r->states('document_request')));
        $text = $r->text();
        $this->assertStringContainsString('rejected: The consultant sent it back.', $text);
        $this->assertStringContainsString('server advance what=document_request on={<name>} to=<stage>', $text);
        $this->assertStringContainsString('reason=<string>: why it was sent back', $text);
    }

    /**
     * v0.72.1: 0.72.0 put `on` and `what` in META, so a MAKE lost its own on= (`server make activity on={lp}` reached
     * its operation without the page and was refused on both boxes). They are stripped on the advance line only.
     */
    public function test_a_make_keeps_its_own_on_and_what_and_a_staged_make_takes_the_advancers_options(): void
    {
        $this->assertSame(['as', 'if_unset', 'operation', 'resource'], WalkResourceRegistry::META, 'on and what are a make\'s options');
        $activity = new class implements WalkResourceMaker
        {
            public function key(): string
            {
                return 'activity';
            }

            public function describe(): array
            {
                return ['purpose' => 'Visits on a page.', 'when' => 'Numbers.', 'when_not' => 'Real visits.',
                    'options' => ['on' => ['type' => 'string', 'required' => true, 'says' => 'the page'], 'what' => ['type' => 'string', 'says' => 'which']]];
            }

            public function make(WalkResourceRun $run, array $options): WalkResourceResult
            {
                return new WalkResourceResult('a1');
            }
        };
        $r = $this->registry()->register($activity);
        $this->assertSame([], $r->validate('activity', 'make', ['on' => '{lp}', 'what' => 'views']));
        $this->assertStringContainsString('needs on=', implode(' ', $r->validate('activity', 'make', [])), 'on= is counted as given, not stripped');

        // A make at a stage also takes what moves it there; the maker's own same-named option keeps its rule.
        $this->assertSame([], $r->validate('document_request', 'make', ['case' => '{c}', 'state' => 'rejected', 'reason' => 'Blurry']));
        $this->assertStringContainsString('takes no option reason', implode(' ', (new WalkResourceRegistry)->register(new class implements WalkResourceMaker
        {
            public function key(): string
            {
                return 'plain';
            }

            public function describe(): array
            {
                return ['purpose' => 'p', 'when' => 'w', 'when_not' => 'n', 'options' => []];
            }

            public function make(WalkResourceRun $run, array $options): WalkResourceResult
            {
                return new WalkResourceResult('p1');
            }
        })->validate('plain', 'make', ['reason' => 'x'])), 'an unknown option is still refused without a stage');
    }

    public function test_a_separate_advancer_with_open_stages_serves_make_and_advance(): void
    {
        $maker = new class implements WalkResourceMaker
        {
            public function key(): string
            {
                return 'case';
            }

            public function describe(): array
            {
                return ['purpose' => 'A case.', 'when' => 'w', 'when_not' => 'n', 'options' => ['package' => ['type' => 'string', 'says' => 'the service']]];
            }

            public function make(WalkResourceRun $run, array $options): WalkResourceResult
            {
                return new WalkResourceResult('c1');
            }
        };
        $advancer = new class implements WalkResourceAdvancer
        {
            public function key(): string
            {
                return 'case';
            }

            public function describe(): array
            {
                return ['purpose' => 'Moves a case.', 'when' => 'w', 'when_not' => 'n', 'options' => [], 'open_stages' => 'one of the case\'s own journey steps'];
            }

            public function states(): array
            {
                return ['review' => 'The consultant reviews.', 'end' => 'Every step done.'];
            }

            public function advanceOptions(): array
            {
                return ['flow' => ['type' => 'string', 'says' => 'journey or consultant']];
            }

            public function advance(WalkResourceRun $run, string $ref, string $to, array $options): WalkResourceResult
            {
                return new WalkResourceResult($ref);
            }
        };
        $r = (new WalkResourceRegistry)->register($maker)->register($advancer);
        $this->assertSame([], $r->validate('case', 'make', ['package' => 'x', 'state' => 'Sign agreement']), 'an open stage is checked at run time');
        $this->assertSame([], $r->validate('case', 'advance', ['on' => '{case}', 'to' => 'pay', 'flow' => 'journey']));
        $this->assertStringContainsString('takes no option package', implode(' ', $r->validate('case', 'advance', ['on' => '{case}', 'to' => 'end', 'package' => 'x'])));
        $text = $r->text();
        $this->assertStringContainsString('state=<stage> makes it already there', $text);
        $this->assertStringContainsString('or one of the case\'s own journey steps', $text);
        $this->assertStringContainsString('review: The consultant reviews.', $text);
        // A resource nothing advances cannot be made at a stage.
        $only = (new WalkResourceRegistry)->register($maker);
        $this->assertStringContainsString('no named stages', implode(' ', $only->validate('case', 'make', ['state' => 'end'])));
    }

    public function test_the_catalogue_finds_undeclared_and_doubled_models(): void
    {
        $c = (new EntityCatalogue)->declare(
            new EntityDeclaration('case', 'state', ['CaseModel', 'CaseApplicant'], 'case', ['opened' => 'A new case.']),
            new EntityDeclaration('fees', 'reference', ['GovernmentFee']),
            new EntityDeclaration('log', 'derived', ['ActivityLog', 'CaseApplicant']),
            new EntityDeclaration('auth_session', 'state', ['Session'], 'auth_session', [], ['revoked' => '09a'], 'auth'),
        );
        $this->assertSame(['Invoice'], $c->undeclared(['CaseModel', 'GovernmentFee', 'ActivityLog', 'Invoice']));
        $this->assertSame(['CaseApplicant' => ['case', 'log']], $c->duplicates());
        $this->assertSame([], $c->undeclared(['Session'], 'auth'));
        $this->assertSame('case', $c->of('CaseModel')?->key);
        $this->assertFalse($c->get('auth_session')->built(), 'a state entity with only planned states is not reachable yet');
        $this->assertTrue($c->get('fees')->built());
        $this->assertSame(1, $c->summary()['states_planned']);
    }

    public function test_a_declaration_refuses_a_bad_tier_or_a_state_entity_with_no_maker(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        new EntityDeclaration('x', 'state', ['X']);
    }
}
