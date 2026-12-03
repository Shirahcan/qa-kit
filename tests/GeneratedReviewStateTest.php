<?php

namespace Shirahcan\QaKit\Tests;

use Shirahcan\QaKit\Models\QaUnit;
use Shirahcan\QaKit\Models\QaWalkScript;

/** Generated register rows carry a review state and their session; curated rows carry neither (v0.15.0). */
class GeneratedReviewStateTest extends RegisterTestCase
{
    public function test_a_generated_check_and_walk_keep_their_review_state_and_session(): void
    {
        $check = QaUnit::create(['key' => 'behaviour:x#gen', 'level' => QaUnit::LEVEL_ATOMIC, 'kind' => QaUnit::KIND_BEHAVIOUR,
            'source' => QaUnit::SOURCE_GENERATED, 'title' => 'A generated check', 'fingerprint' => 'f',
            'review_state' => QaUnit::REVIEW_DRAFT, 'work_session_id' => 'sess-1']);
        $walk = QaWalkScript::create(['unit_key' => $check->key, 'fingerprint' => 'fp', 'script' => 'goto /x',
            'source' => QaUnit::SOURCE_GENERATED, 'review_state' => QaUnit::REVIEW_DRAFT, 'work_session_id' => 'sess-1']);

        $this->assertSame('draft', $check->fresh()->review_state);
        $this->assertSame('sess-1', $check->fresh()->work_session_id);
        $this->assertSame('draft', $walk->fresh()->review_state);
        $this->assertContains(QaUnit::REVIEW_APPROVED, QaUnit::REVIEW_STATES);
    }

    public function test_a_curated_row_has_no_review_state(): void
    {
        $unit = QaUnit::create(['key' => 'route:GET x', 'level' => QaUnit::LEVEL_UNIT, 'kind' => 'route', 'source' => 'routes',
            'title' => 'A route', 'fingerprint' => 'f']);

        $this->assertNull($unit->fresh()->review_state);
        $this->assertNull($unit->fresh()->work_session_id);
    }
}
