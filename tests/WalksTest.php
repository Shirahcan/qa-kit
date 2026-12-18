<?php

namespace Shirahcan\QaKit\Tests;

use Shirahcan\QaKit\Bwl\BwlAnalyzer;
use Shirahcan\QaKit\Models\QaUnit;
use Shirahcan\QaKit\Models\QaWalk;
use Shirahcan\QaKit\Models\QaWalkScript;
use Shirahcan\QaKit\Models\QaWalkStep;

class WalksTest extends RegisterTestCase
{
    private function check(): QaUnit
    {
        return QaUnit::create(['key' => 'behaviour:f#request', 'parent_key' => 'behaviour:f', 'level' => 'atomic', 'kind' => QaUnit::KIND_BEHAVIOUR,
            'source' => 'behaviour', 'title' => 'Request', 'fingerprint' => 'fp1']);
    }

    private function walk(string $engine = QaWalk::ENGINE_TAB, string $by = 'admin-1'): QaWalk
    {
        $script = (new BwlAnalyzer)->check("as maria@example.com\nclick button \"Send request\"\nexpect text \"under review\"");

        return QaWalk::begin($this->check(), $script, $engine, $by);
    }

    public function test_a_walk_moves_step_by_step_and_passes(): void
    {
        $walk = $this->walk();
        $this->assertSame(QaWalk::QUEUED, $walk->status);
        $this->assertSame($walk->id, QaWalk::liveInTabFor('admin-1')?->id);

        $walk->start();
        $walk->actAs('maria@example.com');
        $walk->record(0, QaWalkStep::PASSED);
        $this->assertSame('click', $walk->currentStep()['verb']);
        $walk->record(1, QaWalkStep::PASSED, ['clicked' => 'button "Send request"']);
        $walk->record(2, QaWalkStep::PASSED, ['found' => 'under review']);

        $this->assertSame(QaWalk::PASSED, $walk->fresh()->status);
        $this->assertSame(3, $walk->walkSteps()->count());
        $this->assertNull(QaWalk::liveInTabFor('admin-1'));
    }

    public function test_a_stale_tab_cannot_record_out_of_turn_and_a_failure_ends_the_walk(): void
    {
        $walk = $this->walk();
        $walk->start();
        $walk->record(0, QaWalkStep::PASSED);
        try {
            $walk->record(0, QaWalkStep::PASSED);
            $this->fail('A step out of turn must be refused.');
        } catch (\DomainException $e) {
            $this->assertStringContainsString('reload to resume', $e->getMessage());
        }
        $walk->record(1, QaWalkStep::FAILED, null, 'No button "Send request" on the page');
        $this->assertSame(QaWalk::FAILED, $walk->fresh()->status);
        $this->assertSame('No button "Send request" on the page', $walk->fresh()->error);

        $this->expectException(\DomainException::class);
        $walk->record(2, QaWalkStep::PASSED);
    }

    public function test_on_the_server_unchecked_tab_steps_make_it_partial_not_passed(): void
    {
        $walk = $this->walk(QaWalk::ENGINE_API);
        $walk->start();
        $walk->record(0, QaWalkStep::PASSED);
        $walk->record(1, QaWalkStep::NOT_CHECKED);
        $walk->record(2, QaWalkStep::NOT_CHECKED);

        $this->assertSame(QaWalk::PARTIAL, $walk->fresh()->status);
    }

    public function test_a_script_with_errors_never_becomes_a_walk_and_the_current_script_follows_the_spec(): void
    {
        $check = $this->check();
        try {
            QaWalk::begin($check, (new BwlAnalyzer)->check('tap button "x"'), QaWalk::ENGINE_TAB, 'a');
            $this->fail('A broken script must be refused.');
        } catch (\InvalidArgumentException $e) {
            $this->assertStringContainsString('line 1', $e->getMessage());
        }

        QaWalkScript::create(['unit_key' => $check->key, 'fingerprint' => 'fp1', 'script' => 'goto /x']);
        $this->assertSame('goto /x', QaWalkScript::current($check)?->script);
        $check->forceFill(['fingerprint' => 'fp2'])->save();
        $this->assertNull(QaWalkScript::current($check->fresh()));
    }
    public function test_a_retired_script_is_never_replayed_and_says_what_the_next_write_must_repair(): void
    {
        $check = QaUnit::create(['key' => 'behaviour:f#r', 'level' => 'atomic', 'kind' => QaUnit::KIND_BEHAVIOUR, 'source' => 'behaviour',
            'title' => 'Retired', 'fingerprint' => 'fp-r']);
        $script = QaWalkScript::create(['unit_key' => $check->key, 'fingerprint' => 'fp-r', 'engine' => 'api', 'script' => 'as maria@example.com', 'source' => 'porter']);
        $this->assertSame($script->id, QaWalkScript::current($check, 'api')?->id);

        $script->retire('line 3: advance_test_case made nothing to remember as {case}.');

        $this->assertNull(QaWalkScript::current($check, 'api'));
        $this->assertSame('line 3: advance_test_case made nothing to remember as {case}.', QaWalkScript::lastRetired($check, 'api')?->retired_because);
    }

    public function test_a_tab_walk_belongs_to_the_browser_that_started_it_and_no_other(): void
    {
        $walk = $this->walk();
        $this->assertTrue($walk->belongsToDevice('device-a'), 'A walk that names no browser (an older row) is any browser\'s.');

        $walk->update(['device_id' => 'device-a']);
        $walk = $walk->fresh();
        $this->assertTrue($walk->belongsToDevice('device-a'));
        $this->assertFalse($walk->belongsToDevice('device-b'), 'Another browser or device of the same tester never takes it.');
        $this->assertFalse($walk->belongsToDevice(null));
    }

    public function test_a_guided_run_stops_at_the_start_and_waits_for_the_testers_verdict(): void
    {
        $script = (new BwlAnalyzer)->check("as maria@example.com
goto /client/dashboard");
        $walk = QaWalk::begin($this->check(), $script, QaWalk::ENGINE_TAB, 'admin-1');
        $walk->forceFill(['saved' => array_merge((array) $walk->saved, [QaWalk::GUIDE => ['do' => ['click button "Send request"']]])])->save();
        $walk->start();
        $walk->record(0, QaWalkStep::PASSED);
        $walk->record(1, QaWalkStep::PASSED);

        $this->assertSame(QaWalk::GUIDED, $walk->status, 'The setup is done; the tester tests by hand now.');
        $this->assertTrue($walk->isLive());
        $this->assertSame($walk->id, QaWalk::liveInTabFor('admin-1')?->id);

        $walk->finishGuided(QaWalk::FAILED, 'The banner never showed.');
        $this->assertSame(QaWalk::FAILED, $walk->status);
        $this->assertFalse($walk->isLive());
        $this->expectException(\DomainException::class);
        $walk->finishGuided(QaWalk::PASSED);
    }

    public function test_a_hand_walked_flow_waits_at_each_scene_and_goes_on_when_the_tester_says(): void
    {
        // v0.70.0 (owner 2026-12-18): scene 1's stage (as, goto), then scene 2's stage (as, goto).
        $script = (new BwlAnalyzer)->check("as maria@example.com\ngoto /client/dashboard\nas sam@example.com\ngoto /consultant/dashboard");
        $walk = QaWalk::begin($this->check(), $script, QaWalk::ENGINE_TAB, 'admin-1');
        $walk->forceFill(['saved' => array_merge((array) $walk->saved, [QaWalk::GUIDE => ['pauses' => [2]]])])->save();
        $walk->start();
        $walk->record(0, QaWalkStep::PASSED);
        $walk->record(1, QaWalkStep::PASSED);

        $this->assertSame(QaWalk::GUIDED, $walk->status, 'Scene 1 is set up; the tester takes it.');
        $this->assertTrue($walk->waitsMidway());

        $walk->resumeGuided();
        $this->assertSame(QaWalk::RUNNING, $walk->status);
        $walk->record(2, QaWalkStep::PASSED);
        $walk->record(3, QaWalkStep::PASSED);

        $this->assertSame(QaWalk::GUIDED, $walk->status, 'The last scene waits too, for the story\'s verdict.');
        $this->assertFalse($walk->waitsMidway());
        try {
            $walk->resumeGuided();
            $this->fail('There is no scene after the last one.');
        } catch (\DomainException $e) {
            $this->assertStringContainsString('last scene', $e->getMessage());
        }
        $walk->finishGuided(QaWalk::PASSED);
        $this->assertSame(QaWalk::PASSED, $walk->status);
    }

    public function test_a_run_waiting_on_a_scene_can_be_stopped_and_a_running_one_cannot_be_resumed(): void
    {
        $script = (new BwlAnalyzer)->check("as maria@example.com\ngoto /client/dashboard\ngoto /client/cases");
        $walk = QaWalk::begin($this->check(), $script, QaWalk::ENGINE_TAB, 'admin-1');
        $walk->forceFill(['saved' => array_merge((array) $walk->saved, [QaWalk::GUIDE => ['pauses' => [2]]])])->save();
        $walk->start();
        try {
            $walk->resumeGuided();
            $this->fail('A running walk is not waiting on a scene.');
        } catch (\DomainException) {
        }
        $walk->record(0, QaWalkStep::PASSED);
        $walk->record(1, QaWalkStep::PASSED);
        $walk->finishGuided(QaWalk::STOPPED, 'The tester stopped part way.');
        $this->assertSame(QaWalk::STOPPED, $walk->status);
    }
}
