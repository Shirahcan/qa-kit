<?php

namespace Shirahcan\QaKit\Tests;

use Shirahcan\QaKit\Bwl\BwlAnalyzer;
use Shirahcan\QaKit\Bwl\BwlSpec;
use Shirahcan\QaKit\Generate\AuditGate;
use Shirahcan\QaKit\Generate\DumpReader;
use Shirahcan\QaKit\Walk\WalkResourceMaker;
use Shirahcan\QaKit\Walk\WalkResourceRegistry;
use Shirahcan\QaKit\Walk\WalkResourceResult;
use Shirahcan\QaKit\Walk\WalkResourceRun;

/** v0.35.0: with a registry bound, the gate checks a resource's options and the writer is taught every resource. */
class AuditGateResourcesTest extends RegisterTestCase
{
    public function test_the_gate_checks_resources_and_the_spec_lists_them(): void
    {
        $this->app->instance(WalkResourceRegistry::class, (new WalkResourceRegistry)->register(new class implements WalkResourceMaker
        {
            public function key(): string
            {
                return 'case';
            }

            public function describe(): array
            {
                return ['purpose' => 'A case with its client.', 'when' => 'A walk needs a case.', 'when_not' => 'It exists.',
                    'options' => ['package' => ['type' => 'string', 'required' => true, 'says' => 'the service']]];
            }

            public function make(WalkResourceRun $run, array $options): WalkResourceResult
            {
                return new WalkResourceResult('1');
            }
        }));
        $dumps = new class implements DumpReader
        {
            public function route(string $method, string $uri): ?array { return null; }

            public function page(string $path): bool { return false; }

            public function pageWords(string $path): ?array { return null; }

            public function wordsAnywhere(string $words): bool { return false; }

            public function template(string $slug): ?array { return null; }

            public function model(string $name): ?array { return null; }

            public function operation(string $key): bool { return $key === 'create_test_case'; }

            public function audienceOf(string $person): ?string { return null; }
        };
        $gate = fn (string $s) => array_column((new AuditGate)->check((new BwlAnalyzer)->check($s), $dumps), 'problem');

        $this->assertSame([], $gate('server make case package="study permit" as=case'));
        $this->assertSame([], $gate('server make create_test_case as=case'), 'an older operation still passes');
        $this->assertStringContainsString('takes no option colour', implode(' ', $gate('server make case package=x colour=red as=case')));
        $this->assertStringContainsString('needs package=', implode(' ', $gate('server make case as=case')));
        $this->assertStringContainsString('no resource to fetch called "invoice"', implode(' ', $gate('server fetch invoice as=i')));
        $this->assertStringContainsString('server make case: A case with its client.', BwlSpec::text());
    }
}
