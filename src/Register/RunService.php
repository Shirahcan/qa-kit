<?php

namespace Shirahcan\QaKit\Register;

use Illuminate\Support\Facades\DB;
use Shirahcan\QaKit\Models\QaCoverage;
use Shirahcan\QaKit\Models\QaRun;
use Shirahcan\QaKit\Models\QaScenario;

/**
 * A tester running a scenario. The run records the commit it tested; its evidence names the units it exercised; the
 * HUMAN gives the verdict. A pass covers each atomic unit that the scenario version links AND the run exercised;
 * evidence on a unit the scenario does not link is reported as "exercised, not covered" so the scenario can be widened.
 */
class RunService
{
    public function __construct(private CommitProvider $commits) {}

    public function start(QaScenario $scenario, string $testerId, array $setup = [], string $runner = QaRun::RUNNER_HUMAN): QaRun
    {
        if ($scenario->current_version_id === null) {
            throw new RegisterRefused("{$scenario->key} has no steps yet, so it cannot be run.");
        }
        $open = QaRun::query()->open()->where('tester_user_id', $testerId)->first();
        if ($open !== null) {
            $key = $open->scenarioVersion?->scenario?->key ?? 'another scenario';
            throw new RegisterRefused("You already have a run open on {$key} (run {$open->id}). Finish or abandon it first.");
        }

        return QaRun::create([
            'scenario_version_id' => $scenario->current_version_id, 'tester_user_id' => $testerId, 'runner' => $runner,
            'setup' => $setup, 'commit' => $this->commits->commit(), 'started_at' => now(),
        ]);
    }

    /** @return array{covered: list<string>, exercised_not_linked: list<string>} */
    public function finish(QaRun $run, string $verdict, ?string $notes = null): array
    {
        if (! in_array($verdict, [QaRun::PASSED, QaRun::FAILED, QaRun::ABANDONED], true)) {
            throw new RegisterRefused("A run ends passed, failed or abandoned, not {$verdict}.");
        }
        if (! $run->isOpen()) {
            throw new RegisterRefused("Run {$run->id} already ended {$run->verdict}.");
        }
        $exercised = $run->exercisedKeys();
        $linked = $run->scenarioVersion->unitKeys();
        $covered = $verdict === QaRun::PASSED ? array_values(array_intersect($exercised, $linked)) : [];

        DB::transaction(function () use ($run, $verdict, $notes, $covered) {
            $run->forceFill(['verdict' => $verdict, 'notes' => $notes, 'finished_at' => now()])->save();
            foreach ($covered as $key) {
                QaCoverage::query()->updateOrCreate(['unit_key' => $key], ['last_passed_run_id' => $run->id, 'commit' => $run->commit, 'stale' => false]);
            }
        });

        return ['covered' => $covered, 'exercised_not_linked' => array_values(array_diff($exercised, $linked))];
    }
}
