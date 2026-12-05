<?php

namespace Shirahcan\QaKit\Tests;

use Shirahcan\QaKit\Work\WorkSession;
use Shirahcan\QaKit\Work\WorkStep;

/** Work sessions shared from Portify (v0.29.0, owner 2026-12-05). */
class WorkSessionTablesTest extends RegisterTestCase
{
    public function test_a_session_logs_steps_in_order(): void
    {
        $s = WorkSession::create(['kind' => 'walkthrough', 'goal' => 'g', 'owner_user_id' => 'u1', 'status' => 'running']);

        $a = $s->appendStep(['type' => 'say', 'summary' => 'one']);
        $b = $s->appendStep(['type' => 'result', 'tool' => 'browse', 'summary' => 'two', 'data' => ['x' => 1]]);

        $this->assertSame([1, 2], [$a->seq, $b->seq]);
        $this->assertSame(['one', 'two'], $s->steps()->pluck('summary')->all());
        $this->assertSame(['x' => 1], WorkStep::query()->where('seq', 2)->first()->data);
        $this->assertTrue($s->isOpen());
        $this->assertSame('qa_work_sessions', $s->getTable());
    }
}
