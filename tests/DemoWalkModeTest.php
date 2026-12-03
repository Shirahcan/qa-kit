<?php

namespace Shirahcan\QaKit\Tests;

use Shirahcan\QaKit\Models\QaWalk;

/** A walk played as a demo (2026-12-03) is not a test run: `tests()` leaves it out. */
class DemoWalkModeTest extends RegisterTestCase
{
    public function test_a_demo_run_is_not_a_test_run(): void
    {
        $base = ['unit_key' => 'demo:1', 'engine' => QaWalk::ENGINE_TAB, 'status' => QaWalk::PASSED, 'started_by' => 'admin-1'];
        $test = QaWalk::create($base);
        $demo = QaWalk::create([...$base, 'mode' => QaWalk::MODE_DEMO]);

        $this->assertSame([$test->id], QaWalk::query()->tests()->pluck('id')->all());
        $this->assertTrue($demo->fresh()->isDemo());
        $this->assertFalse($test->fresh()->isDemo());
    }
}
