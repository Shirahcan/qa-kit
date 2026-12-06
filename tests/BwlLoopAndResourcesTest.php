<?php

namespace Shirahcan\QaKit\Tests;

use PHPUnit\Framework\TestCase;
use Shirahcan\QaKit\Bwl\Bwl;
use Shirahcan\QaKit\Bwl\BwlAnalyzer;
use Shirahcan\QaKit\Bwl\BwlLoop;
use Shirahcan\QaKit\Bwl\BwlParser;
use Shirahcan\QaKit\Walk\WalkResourceFetcher;
use Shirahcan\QaKit\Walk\WalkResourceMaker;
use Shirahcan\QaKit\Walk\WalkResourceRegistry;
use Shirahcan\QaKit\Walk\WalkResourceResult;
use Shirahcan\QaKit\Walk\WalkResourceRun;

/** v0.35.0 (owner 2026-12-05): make / fetch by resource, if_unset, dotted reads, and the loop written out at the cursor. */
class BwlLoopAndResourcesTest extends TestCase
{
    private const LOOP = <<<'BWL'
        server make case package="study permit" as=case
        server fetch applicants case={case} as=applicants
        for each applicant in {applicants} at least 1
          as consultant@example.com
          goto /consultant/cases/{case}/applicants/{applicant.id}
          expect text "{applicant.given_name}"
        end each
        expect text "Done"
        BWL;

    public function test_make_fetch_and_if_unset_parse(): void
    {
        $s = (new BwlParser)->parse("server make case package=\"study permit\" if_unset as=case\nserver fetch invoice case={case} as=inv");
        $this->assertSame([], $s->problems);
        $this->assertSame(['operation' => 'case', 'if_unset' => '1', 'package' => 'study permit', 'as' => 'case'], $s->steps[0]->args['params']);
        $this->assertSame(['resource' => 'invoice', 'case' => '{case}', 'as' => 'inv'], $s->steps[1]->args['params']);
    }

    public function test_the_analyzer_reads_dotted_names_and_needs_as_on_fetch(): void
    {
        $a = new BwlAnalyzer;
        $this->assertSame([], $a->check("server fetch invoice case={case} as=inv\nexpect text \"{inv.amount}\"", ['case'])->problems);
        $this->assertFalse($a->check('server fetch invoice case={case}', ['case'])->ok(), 'fetch needs as=');
        // v0.38.0 (Portify plan walk-named-fetchers 07, owner 2026-12-06): a raw record line is never valid.
        $raw = $a->check("server fetch record model=Invoice where=\"case_id={case}\" as=inv", ['case']);
        $this->assertFalse($raw->ok());
        $this->assertStringContainsString('craft a named fetcher', $raw->problems[0]->message);
        $this->assertFalse($a->check('server make record model=CaseNote as=n')->ok());
        $this->assertFalse($a->check('server make case if_unset')->ok(), 'if_unset needs as=');
        $this->assertStringContainsString('{inv.amount} is read before', $a->check('expect text "{inv.amount}"')->problems[0]->message);
    }

    public function test_a_loop_parses_and_analyzes_with_its_item_known_inside_only(): void
    {
        $a = new BwlAnalyzer;
        $s = $a->check(self::LOOP);
        $this->assertSame([], $s->problems);
        $this->assertSame(['item' => 'applicant', 'list' => 'applicants', 'min' => 1], $s->steps[2]->args);
        $this->assertFalse($a->check(self::LOOP."\nexpect text \"{applicant.id}\"")->ok(), 'the item is gone after end each');
        $this->assertFalse($a->check("for each x in {xs}\nend each")->ok(), 'the list must be saved first');
        $this->assertFalse($a->check("save xs = a\nfor each x in {xs}")->ok(), 'a loop must be closed');
        $this->assertFalse($a->check('end each')->ok());
        $deep = "save a = 1\nsave b = 1\nsave c = 1\nfor each x in {a}\nfor each y in {b}\nfor each z in {c}\nend each\nend each\nend each";
        $this->assertStringContainsString('no deeper', $a->check($deep)->problems[0]->message);
        $this->assertNotSame([], (new BwlParser)->parse('for each xs in {xs}')->problems, 'item and list need their own names');
    }

    public function test_the_loop_is_written_out_at_the_cursor(): void
    {
        $steps = array_map(fn ($s) => $s->toArray(), (new BwlParser)->parse(self::LOOP)->steps);
        $saved = WalkResourceResult::flatten(['case' => '9']) + (new WalkResourceResult(null, [['id' => 'a1', 'given_name' => 'Sam'], ['id' => 'a2', 'given_name' => 'Ada']]))->saved('applicants');
        $this->assertSame('2', $saved['applicants.count']);
        $this->assertSame('Ada', $saved['applicants.last.given_name']);

        $out = BwlLoop::expand($steps, 2, $saved);

        $this->assertSame(2, $out['items']);
        $verbs = array_map(fn ($s) => $s['verb'], $out['steps']);
        $this->assertSame(['server', 'server', 'for', 'as', 'goto', 'expect', 'as', 'goto', 'expect', 'expect'], $verbs);
        $this->assertSame(2, $out['steps'][2]['args']['expanded']);
        $this->assertSame('/consultant/cases/{case}/applicants/{applicants.1.id}', $out['steps'][7]['args']['path']);
        $this->assertSame(['list' => 'applicants', 'index' => 1, 'of' => 2], $out['steps'][8]['loop'][0]);
        $this->assertSame(6, $out['steps'][8]['line'], 'each copy keeps its line');
        $this->assertSame('Ada', Bwl::fill($out['steps'][8]['args']['words'] ?? $out['steps'][8]['args']['value'] ?? '{applicants.1.given_name}', $saved));
    }

    public function test_an_empty_list_a_required_item_and_the_ceiling(): void
    {
        $steps = array_map(fn ($s) => $s->toArray(), (new BwlParser)->parse("for each x in {xs}\nexpect text \"{x.id}\"\nend each\nexpect text \"After\"")->steps);
        $out = BwlLoop::expand($steps, 0, ['xs.count' => '0']);
        $this->assertSame(['for', 'expect'], array_map(fn ($s) => $s['verb'], $out['steps']));
        $this->assertStringContainsString('0 times', $out['note']);

        $steps[0]['args']['min'] = 1;
        $this->expectExceptionMessage('needs at least 1');
        BwlLoop::expand($steps, 0, ['xs.count' => '0']);
    }

    public function test_over_the_ceiling_or_not_a_list_is_refused(): void
    {
        $steps = array_map(fn ($s) => $s->toArray(), (new BwlParser)->parse("for each x in {xs}\nend each")->steps);
        try {
            BwlLoop::expand($steps, 0, ['xs.count' => '51']);
            $this->fail('over the ceiling');
        } catch (\DomainException $e) {
            $this->assertStringContainsString('at most 50', $e->getMessage());
        }
        $this->expectExceptionMessage('is not a list');
        BwlLoop::expand($steps, 0, ['xs' => 'one value']);
    }

    public function test_the_registry_validates_options_and_describes_its_resources(): void
    {
        $registry = (new WalkResourceRegistry)->register($this->caseMaker())->register($this->invoiceFetcher());

        $this->assertSame([], $registry->validate('case', 'make', ['operation' => 'case', 'package' => 'x', 'as' => 'case', 'if_unset' => '1']));
        $this->assertStringContainsString('takes no option colour', $registry->validate('case', 'make', ['package' => 'x', 'colour' => 'red'])[0]);
        $this->assertStringContainsString('needs package=', $registry->validate('case', 'make', [])[0]);
        $this->assertStringContainsString('Use one of: case', $registry->validate('cake', 'make', [])[0]);
        $this->assertSame([], $registry->validate('invoice', 'fetch', ['case' => '{case}', 'anything' => 'goes']), 'an open resource takes more options');
        $this->assertSame('case', $registry->ownerOf('App\Models\CaseModel'));
        $this->assertStringContainsString('server make case: A case', $registry->text());
        $this->assertStringContainsString('package=<string> (required)', $registry->text());
    }

    private function caseMaker(): WalkResourceMaker
    {
        return new class implements WalkResourceMaker
        {
            public function key(): string
            {
                return 'case';
            }

            public function describe(): array
            {
                return ['purpose' => 'A case with its client.', 'when' => 'A walk needs a case.', 'when_not' => 'The case exists.',
                    'options' => ['package' => ['type' => 'string', 'required' => true, 'says' => 'the service']], 'owns' => ['App\Models\CaseModel']];
            }

            public function make(WalkResourceRun $run, array $options): WalkResourceResult
            {
                return new WalkResourceResult('9');
            }
        };
    }

    private function invoiceFetcher(): WalkResourceFetcher
    {
        return new class implements WalkResourceFetcher
        {
            public function key(): string
            {
                return 'invoice';
            }

            public function describe(): array
            {
                return ['purpose' => 'A case\'s invoice.', 'when' => 'A walk reads an amount.', 'when_not' => 'Never for a real case.', 'options' => [], 'open' => true];
            }

            public function fetch(WalkResourceRun $run, array $options): WalkResourceResult
            {
                return WalkResourceResult::nothing('none');
            }
        };
    }
}
