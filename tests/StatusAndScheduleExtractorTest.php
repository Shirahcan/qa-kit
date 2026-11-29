<?php

namespace Shirahcan\QaKit\Tests;

use Illuminate\Console\Scheduling\Schedule;
use Shirahcan\QaKit\Extract\ScheduleExtractor;
use Shirahcan\QaKit\Extract\StatusExtractor;

class StatusAndScheduleExtractorTest extends RegisterTestCase
{
    private function keys(iterable $units): array
    {
        $out = [];
        foreach ($units as $u) {
            $out[] = $u->key;
        }

        return $out;
    }

    public function test_statuses_come_from_constants_and_transitions_only_from_the_provider(): void
    {
        $with = new StatusExtractor([['model' => FakeTracker::class, 'prefix' => 'STAGE_', 'transitions' => fn () => ['intake' => ['review']]]]);
        $this->assertSame(['status:FakeTracker:intake', 'status:FakeTracker:intake#to:review', 'status:FakeTracker:review'], $this->keys($with->extract()));

        $without = new StatusExtractor([['model' => FakeTracker::class, 'prefix' => 'STAGE_']]);
        $this->assertSame(['status:FakeTracker:intake', 'status:FakeTracker:review'], $this->keys($without->extract()), 'never invented');
    }

    public function test_each_scheduled_command_is_a_unit_and_senders_are_marked(): void
    {
        $schedule = new Schedule;
        $schedule->command('porter:deadline-sentinel')->hourly();
        $schedule->command('cache:prune-stale-tags')->daily();
        $schedule->command('porter:deadline-sentinel --quiet')->daily();

        $keys = $this->keys((new ScheduleExtractor($schedule, ['porter:deadline-sentinel']))->extract());

        $this->assertSame([
            'schedule:porter:deadline-sentinel', 'schedule:porter:deadline-sentinel#runs', 'schedule:porter:deadline-sentinel#sends',
            'schedule:cache:prune-stale-tags', 'schedule:cache:prune-stale-tags#runs',
        ], $keys);
    }
}

class FakeTracker
{
    public const STAGE_INTAKE = 'intake';

    public const STAGE_REVIEW = 'review';

    public const OTHER = 'x';
}
