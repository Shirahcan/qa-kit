<?php

namespace Shirahcan\QaKit\Tests;

use Shirahcan\QaKit\Models\QaClaim;
use Shirahcan\QaKit\Models\QaRun;
use Shirahcan\QaKit\Models\QaRunEvidence;
use Shirahcan\QaKit\Models\QaScenario;
use Shirahcan\QaKit\Models\QaTester;
use Shirahcan\QaKit\Models\QaUnit;
use Shirahcan\QaKit\Register\ClaimExpiry;
use Shirahcan\QaKit\Register\ClaimService;
use Shirahcan\QaKit\Register\CommitProvider;
use Shirahcan\QaKit\Register\CoverageCalculator;
use Shirahcan\QaKit\Register\RegisterRefused;
use Shirahcan\QaKit\Register\RunService;
use Shirahcan\QaKit\Register\TesterService;

/**
 * Two groups, two phases: developers test everything first; non-technical testers then try only what a person sees,
 * and only what the developers passed.
 */
class PhasesAndTestersTest extends RegisterTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['qa-kit.ux_kinds' => ['page']]);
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
        $u = fn (array $a) => QaUnit::create($a + ['source' => 'x', 'fingerprint' => 'f', 'feature_key' => 'feature:notes']);
        QaUnit::create(['key' => 'feature:notes', 'level' => 'feature', 'kind' => 'feature', 'source' => 'areas', 'title' => 'Notes', 'fingerprint' => 'f']);
        $u(['key' => 'page:/notes', 'level' => 'unit', 'kind' => 'page', 'title' => 'Notes page', 'parent_key' => 'feature:notes']);
        $u(['key' => 'page:/notes#state:empty', 'level' => 'atomic', 'kind' => 'page_state', 'title' => 'Empty', 'parent_key' => 'page:/notes']);
        $u(['key' => 'route:POST notes', 'level' => 'unit', 'kind' => 'route', 'title' => 'Save a note', 'parent_key' => 'feature:notes']);
        $u(['key' => 'route:POST notes#refuse:422', 'level' => 'atomic', 'kind' => 'route', 'title' => '422', 'parent_key' => 'route:POST notes']);
    }

    private function scenario(): QaScenario
    {
        $s = QaScenario::create(['key' => 'S1', 'title' => 'Notes', 'status' => QaScenario::STATUS_APPROVED, 'origin' => QaScenario::ORIGIN_IMPORTED]);
        $s->revise(['Open notes'], ['It shows'], null, null, ['page:/notes#state:empty', 'route:POST notes#refuse:422']);

        return $s->fresh();
    }

    private function pass(QaScenario $s, string $tester, string $phase): array
    {
        $runs = app(RunService::class);
        $run = $runs->start($s, $tester, [], QaRun::RUNNER_HUMAN, $phase);
        foreach (['page:/notes#state:empty', 'route:POST notes#refuse:422'] as $key) {
            QaRunEvidence::create(['run_id' => $run->id, 'kind' => 'request', 'unit_key' => $key, 'created_at' => now()]);
        }

        return $runs->finish($run, QaRun::PASSED);
    }

    public function test_ui_ux_waits_for_the_developers_and_covers_only_what_a_person_sees(): void
    {
        $s = $this->scenario();
        try {
            app(RunService::class)->start($s, 'bukky', [], QaRun::RUNNER_HUMAN, QaRun::PHASE_UX);
            $this->fail('UI/UX testing started before the developers passed it.');
        } catch (RegisterRefused $e) {
            $this->assertStringContainsString('not ready for UI/UX testing', $e->getMessage());
        }

        $this->assertSame(['page:/notes#state:empty', 'route:POST notes#refuse:422'], $this->pass($s, 'lanre', QaRun::PHASE_DEV)['covered']);
        $this->assertSame(['page:/notes#state:empty'], $this->pass($s, 'bukky', QaRun::PHASE_UX)['covered']);

        $calc = app(CoverageCalculator::class);
        $this->assertSame(2, $calc->for('feature:notes')['covered']);
        $ux = $calc->for('feature:notes', 50, QaRun::PHASE_UX);
        $this->assertSame([1, 1], [$ux['total'], $ux['covered']], 'UI/UX counts only the page check.');
    }

    public function test_claims_are_per_phase_and_a_technical_unit_has_no_ui_ux_phase(): void
    {
        $claims = app(ClaimService::class);
        $claims->claim('page:/notes', 'lanre', QaRun::PHASE_DEV);
        $this->assertSame(QaRun::PHASE_UX, $claims->claim('page:/notes', 'bukky', QaRun::PHASE_UX)->phase);

        $this->expectException(RegisterRefused::class);
        $claims->claim('route:POST notes', 'bukky', QaRun::PHASE_UX);
    }

    public function test_a_tester_has_one_group_and_moving_them_releases_their_claims(): void
    {
        $testers = app(TesterService::class);
        $this->assertSame(QaRun::PHASE_UX, $testers->set('bukky', QaTester::NON_TECHNICAL, 'admin')->phase());
        app(ClaimService::class)->claim('page:/notes', 'bukky', QaRun::PHASE_UX);

        $moved = $testers->set('bukky', QaTester::DEVELOPER);
        $this->assertSame(QaTester::DEVELOPER, $moved->group);
        $this->assertSame('admin', $moved->added_by, 'Regrouping keeps who added them.');
        $this->assertSame(0, QaClaim::query()->active()->where('tester_user_id', 'bukky')->count());

        $this->assertTrue($testers->remove('bukky'));
        $this->assertNull($testers->find('bukky'));

        $this->expectException(RegisterRefused::class);
        $testers->set('bukky', 'manager');
    }
}
