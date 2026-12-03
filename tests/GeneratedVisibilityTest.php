<?php

namespace Shirahcan\QaKit\Tests;

use Shirahcan\QaKit\Models\QaUnit;
use Shirahcan\QaKit\Models\QaWalkScript;
use Shirahcan\QaKit\Register\ClaimExpiry;
use Shirahcan\QaKit\Register\ClaimService;
use Shirahcan\QaKit\Register\RegisterRefused;

/** Testers see a generated row only once approved; a curated check always replaces its generated twin (v0.15.0). */
class GeneratedVisibilityTest extends RegisterTestCase
{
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
        QaUnit::create(['key' => 'feature:x', 'level' => QaUnit::LEVEL_FEATURE, 'kind' => 'feature', 'source' => 'map', 'title' => 'X', 'fingerprint' => 'f']);
    }

    private function generated(string $key, string $state, string $title = 'Pays for the service'): QaUnit
    {
        return QaUnit::create(['key' => $key, 'parent_key' => 'feature:x', 'level' => QaUnit::LEVEL_UNIT, 'kind' => QaUnit::KIND_BEHAVIOUR,
            'source' => QaUnit::SOURCE_GENERATED, 'title' => $title, 'fingerprint' => 'f', 'review_state' => $state, 'work_session_id' => 's1']);
    }

    public function test_drafts_are_hidden_from_testers_and_approved_ones_shown(): void
    {
        $this->generated('gen:draft', QaUnit::REVIEW_DRAFT, 'A draft');
        $this->generated('gen:sent', QaUnit::REVIEW_SENT_BACK, 'Sent back');
        $this->generated('gen:ok', QaUnit::REVIEW_APPROVED, 'Approved');

        $seen = QaUnit::query()->visibleToTesters()->pluck('key')->all();

        $this->assertContains('feature:x', $seen, 'curated rows are always visible');
        $this->assertContains('gen:ok', $seen);
        $this->assertNotContains('gen:draft', $seen);
        $this->assertNotContains('gen:sent', $seen);
    }

    public function test_a_draft_cannot_be_claimed(): void
    {
        $this->generated('gen:draft', QaUnit::REVIEW_DRAFT);

        $this->expectException(RegisterRefused::class);
        $this->expectExceptionMessage('waiting for review');
        app(ClaimService::class)->claim('gen:draft', 'tester-1');
    }

    public function test_a_curated_check_retires_its_generated_twin_and_its_walks(): void
    {
        $this->generated('gen:pay', QaUnit::REVIEW_APPROVED);
        QaWalkScript::create(['unit_key' => 'gen:pay', 'fingerprint' => 'fp', 'script' => 'goto /x', 'source' => QaUnit::SOURCE_GENERATED, 'review_state' => QaUnit::REVIEW_APPROVED]);
        QaUnit::create(['key' => 'behaviour:x#pays', 'parent_key' => 'feature:x', 'level' => QaUnit::LEVEL_UNIT, 'kind' => QaUnit::KIND_BEHAVIOUR,
            'source' => 'behaviour', 'title' => 'Pays for the service', 'fingerprint' => 'f']);

        $this->assertSame(1, QaUnit::retireGeneratedFor('behaviour:x#pays'));

        $twin = QaUnit::query()->where('key', 'gen:pay')->first();
        $this->assertSame(QaUnit::REVIEW_RETIRED, $twin->review_state);
        $this->assertNotNull($twin->retired_at);
        $this->assertSame('a curated check replaced it', QaWalkScript::query()->where('unit_key', 'gen:pay')->value('retired_because'));
        $this->assertNull(QaUnit::query()->where('key', 'behaviour:x#pays')->value('retired_at'), 'the curated row stays');
        $this->assertSame(0, QaUnit::retireGeneratedFor('behaviour:x#pays'), 'running it again changes nothing');
    }
}
