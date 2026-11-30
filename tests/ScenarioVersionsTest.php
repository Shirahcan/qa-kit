<?php

namespace Shirahcan\QaKit\Tests;

use Shirahcan\QaKit\Models\QaScenario;

class ScenarioVersionsTest extends RegisterTestCase
{
    public function test_a_scenario_keeps_its_meta(): void
    {
        $s = QaScenario::create(['key' => 'M-001', 'title' => 'x', 'status' => 'draft', 'origin' => 'human', 'priority' => 'P2', 'meta' => ['role' => 'client', 'routes' => ['/a']]]);
        $this->assertSame(['role' => 'client', 'routes' => ['/a']], $s->fresh()->meta);
    }

    public function test_each_revision_is_a_new_version_with_its_own_units(): void
    {
        $s = QaScenario::create(['key' => 'ADM-PEOPLE-001', 'title' => 'Find a person', 'status' => QaScenario::STATUS_APPROVED, 'origin' => QaScenario::ORIGIN_IMPORTED]);

        $v1 = $s->revise(['Open People'], ['The person is found'], 'u1', 'imported', ['page:/admin/people#state:loading', 'page:/admin/people#role:admin']);
        $v2 = $s->revise(['Open People', 'Search'], ['Found by email too'], 'u2', 'search added', ['page:/admin/people#role:admin']);

        $this->assertSame([1, 2], $s->versions()->pluck('version')->all());
        $this->assertSame($v2->id, $s->fresh()->current_version_id);
        $this->assertSame(['page:/admin/people#role:admin', 'page:/admin/people#state:loading'], $v1->unitKeys());
        $this->assertSame(['page:/admin/people#role:admin'], $v2->unitKeys());
        $this->assertSame(['Open People'], $v1->fresh()->steps, 'an earlier version is never edited');
    }
}
