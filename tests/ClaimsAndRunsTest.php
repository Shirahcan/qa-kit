<?php

namespace Shirahcan\QaKit\Tests;

use Shirahcan\QaKit\Models\QaClaim;
use Shirahcan\QaKit\Models\QaRun;
use Shirahcan\QaKit\Models\QaRunEvidence;
use Shirahcan\QaKit\Models\QaScenario;

class ClaimsAndRunsTest extends RegisterTestCase
{
    public function test_a_claim_stops_being_active_when_it_expires_or_is_released(): void
    {
        QaClaim::create(['unit_key' => 'a', 'tester_user_id' => 't1', 'claimed_at' => now(), 'expires_at' => now()->addDay()]);
        QaClaim::create(['unit_key' => 'b', 'tester_user_id' => 't1', 'claimed_at' => now()->subDays(8), 'expires_at' => now()->subDay()]);
        QaClaim::create(['unit_key' => 'c', 'tester_user_id' => 't1', 'claimed_at' => now(), 'expires_at' => now()->addDay(), 'released_at' => now()]);

        $this->assertSame(['a'], QaClaim::query()->active()->pluck('unit_key')->all());
    }

    public function test_a_run_lists_the_units_its_evidence_exercised(): void
    {
        $s = QaScenario::create(['key' => 'S1', 'title' => 's', 'status' => 'approved', 'origin' => 'human']);
        $v = $s->revise(['x'], ['y'], null, null, []);
        $run = QaRun::create(['scenario_version_id' => $v->id, 'tester_user_id' => 't1', 'started_at' => now()]);
        foreach (['u#b', 'u#a', 'u#a', null] as $key) {
            QaRunEvidence::create(['run_id' => $run->id, 'kind' => 'request', 'unit_key' => $key, 'created_at' => now()]);
        }

        $this->assertTrue($run->isOpen());
        $this->assertSame(['u#a', 'u#b'], $run->exercisedKeys());
        $this->assertSame(1, QaRun::query()->open()->count());
    }
}
