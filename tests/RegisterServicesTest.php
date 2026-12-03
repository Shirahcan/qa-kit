<?php

namespace Shirahcan\QaKit\Tests;

use Shirahcan\QaKit\Extract\ExtractedUnit;
use Shirahcan\QaKit\Extract\UnitExtractor;
use Shirahcan\QaKit\Extract\UnitTreeWriter;
use Shirahcan\QaKit\Models\QaRun;
use Shirahcan\QaKit\Models\QaRunEvidence;
use Shirahcan\QaKit\Models\QaScenario;
use Shirahcan\QaKit\Models\QaUnit;
use Shirahcan\QaKit\Register\ClaimExpiry;
use Shirahcan\QaKit\Register\ClaimService;
use Shirahcan\QaKit\Register\CommitProvider;
use Shirahcan\QaKit\Register\CoverageCalculator;
use Shirahcan\QaKit\Register\RegisterRefused;
use Shirahcan\QaKit\Register\RunService;

class RegisterServicesTest extends RegisterTestCase
{
    private string $title = 'Notes';

    private string $rules = 'required';

    protected function setUp(): void
    {
        parent::setUp();
        $this->app->instance(ClaimExpiry::class, new class implements ClaimExpiry
        {
            public function days(): int
            {
                return 7;
            }
        });
        $this->app->instance(CommitProvider::class, new class implements CommitProvider
        {
            public function commit(): ?string
            {
                return 'abc123';
            }
        });
        $this->write();
        // A feature holding the unit, as AreaMapper would leave it.
        QaUnit::create(['key' => 'feature:notes', 'level' => 'feature', 'kind' => 'feature', 'source' => 'areas', 'title' => 'Notes', 'fingerprint' => 'f']);
        QaUnit::query()->where('key', 'like', 'route:%')->update(['feature_key' => 'feature:notes']);
        QaUnit::query()->where('key', 'route:POST notes')->update(['parent_key' => 'feature:notes']);
    }

    private function write(): void
    {
        $title = $this->title;
        $rules = $this->rules;
        (new UnitTreeWriter)->write(new class($title, $rules) implements UnitExtractor
        {
            public function __construct(private string $title, private string $rules) {}

            public function source(): string
            {
                return 'routes';
            }

            public function extract(): iterable
            {
                yield ExtractedUnit::unit('route:POST notes', 'route', $this->title);
                yield ExtractedUnit::atomic('route:POST notes', 'field:body', 'field', 'body', ['rules' => $this->rules]);
                yield ExtractedUnit::atomic('route:POST notes', 'refuse:422', 'refusal', '422');
            }
        });
    }

    public function test_claims_cover_what_is_inside_renew_and_expire(): void
    {
        $claims = app(ClaimService::class);
        $claims->claim('feature:notes', 'sofia');

        try {
            $claims->claim('route:POST notes#field:body', 'lanre');
            $this->fail('An atomic inside a claimed feature was claimable.');
        } catch (RegisterRefused $e) {
            $this->assertStringContainsString('feature:notes is claimed by sofia', $e->getMessage());
        }

        $renewed = $claims->claim('feature:notes', 'sofia');
        $this->assertSame(1, \Shirahcan\QaKit\Models\QaClaim::count());
        $this->assertTrue($renewed->expires_at->greaterThan(now()->addDays(6)));
        $this->assertSame('sofia', $claims->holders('route:POST notes')[0]['tester']);

        $this->travel(8)->days();
        $this->assertSame('lanre', $claims->claim('route:POST notes', 'lanre')->tester_user_id);
        // ...and now the feature above it is refused to sofia.
        $this->expectException(RegisterRefused::class);
        $claims->claim('feature:notes', 'sofia');
    }

    public function test_a_developer_claim_names_its_fixer_and_a_check_inside_it_finds_them(): void
    {
        $claims = app(ClaimService::class);
        $this->assertNull($claims->fixerFor('route:POST notes#field:body'));

        $claims->claim('feature:notes', 'sofia', QaRun::PHASE_DEV, 'lanre');
        $this->assertSame('lanre', $claims->fixerFor('route:POST notes#field:body'));
        $this->assertSame('lanre', $claims->holders('route:POST notes')[0]['fixer']);

        // Renewing without naming one keeps the fixer; naming another changes it.
        $claims->claim('feature:notes', 'sofia');
        $this->assertSame('lanre', $claims->fixerFor('route:POST notes'));
        $claims->claim('feature:notes', 'sofia', QaRun::PHASE_DEV, 'ade');
        $this->assertSame('ade', $claims->fixerFor('route:POST notes#refuse:422'));

        // Running one check claims it for the runner, naming nobody: the feature's named fixer still decides.
        $claims->claim('route:POST notes', 'sofia');
        $this->assertSame('ade', $claims->fixerFor('route:POST notes#field:body'));
        $this->assertSame('feature:notes', $claims->fixerClaim('route:POST notes#field:body')->unit_key);
        $claims->release('route:POST notes', 'sofia');

        // A claim that names nobody: the claimer fixes it. A released claim names nobody at all.
        $claims->release('feature:notes', 'sofia');
        $claims->claim('route:POST notes', 'ade');
        $this->assertSame('ade', $claims->fixerFor('route:POST notes#field:body'));
        $claims->release('route:POST notes', 'ade');
        $this->assertNull($claims->fixerFor('route:POST notes#field:body'));
    }

    public function test_a_pass_covers_only_linked_and_exercised_atomics_and_staleness_drops_it(): void
    {
        $s = QaScenario::create(['key' => 'S1', 'title' => 's', 'status' => 'approved', 'origin' => 'human']);
        $s->revise(['Add a note'], ['It saves'], null, null, ['route:POST notes#field:body', 'route:POST notes#refuse:422']);
        $runs = app(RunService::class);

        $failed = $runs->start($s, 'sofia');
        $this->assertSame('abc123', $failed->commit);
        $this->assertSame([], $runs->finish($failed, QaRun::FAILED)['covered']);

        $run = $runs->start($s, 'sofia');
        foreach (['route:POST notes#field:body', 'route:GET notes'] as $key) {
            QaRunEvidence::create(['run_id' => $run->id, 'kind' => 'request', 'unit_key' => $key, 'created_at' => now()]);
        }
        try {
            $runs->start($s, 'sofia');
            $this->fail('A second open run was allowed.');
        } catch (RegisterRefused $e) {
            $this->assertStringContainsString('already have a run open on S1', $e->getMessage());
        }
        $result = $runs->finish($run, QaRun::PASSED);

        $this->assertSame(['route:POST notes#field:body'], $result['covered']);
        $this->assertSame(['route:GET notes'], $result['exercised_not_linked']);
        $coverage = app(CoverageCalculator::class)->for('feature:notes');
        $this->assertSame([2, 1, 50.0, ['route:POST notes#refuse:422']], [$coverage['total'], $coverage['covered'], $coverage['percent'], $coverage['uncovered']]);

        $this->title = 'Notes, renamed';
        $this->write();
        $this->assertSame(1, app(CoverageCalculator::class)->for('route:POST notes')['covered'], 'Rewording is not a code change.');

        $this->rules = 'required|max:500';
        $this->write();
        $this->assertSame(0, app(CoverageCalculator::class)->for('route:POST notes')['covered'], 'A changed rule needs retesting.');
    }
}
