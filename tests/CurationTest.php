<?php

namespace Shirahcan\QaKit\Tests;

use Shirahcan\QaKit\Models\QaUnit;
use Shirahcan\QaKit\Register\ClaimExpiry;
use Shirahcan\QaKit\Register\ClaimService;
use Shirahcan\QaKit\Register\RegisterRefused;

/** v0.22.0: only curated work is claimed; a draft is visible but not claimable, a paused node says why. */
class CurationTest extends RegisterTestCase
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
        config(['qa-kit.curation.default' => 'draft']);
        $this->node('suite:s', QaUnit::LEVEL_SUITE, null, 'suite:s', null, []);
        $this->node('feature:done', QaUnit::LEVEL_FEATURE, 'suite:s', 'suite:s', null, ['curation' => 'curated']);
        $this->node('feature:done.sub', QaUnit::LEVEL_FEATURE, 'feature:done', 'suite:s', null, []);
        $this->node('feature:rough', QaUnit::LEVEL_FEATURE, 'suite:s', 'suite:s', null, []);
        $this->node('feature:held', QaUnit::LEVEL_FEATURE, 'suite:s', 'suite:s', null, ['curation' => 'paused', 'curation_note' => 'Overhaul coming']);
        $this->node('behaviour:done#pays', QaUnit::LEVEL_ATOMIC, 'feature:done', 'suite:s', 'feature:done.sub', []);
        $this->node('behaviour:rough#pays', QaUnit::LEVEL_ATOMIC, 'feature:rough', 'suite:s', 'feature:rough', []);
        $this->node('behaviour:held#pays', QaUnit::LEVEL_ATOMIC, 'feature:held', 'suite:s', 'feature:held', []);
    }

    private function node(string $key, string $level, ?string $parent, string $suite, ?string $feature, array $detail, array $extra = []): QaUnit
    {
        return QaUnit::create(array_merge(['key' => $key, 'parent_key' => $parent, 'level' => $level, 'kind' => $level === QaUnit::LEVEL_ATOMIC ? QaUnit::KIND_BEHAVIOUR : $level,
            'source' => 'map', 'title' => ucfirst($key), 'fingerprint' => 'f', 'suite_key' => $suite, 'feature_key' => $feature, 'detail' => $detail], $extra));
    }

    private function state(string $key): string
    {
        return QaUnit::query()->where('key', $key)->sole()->curation()['state'];
    }

    public function test_a_node_takes_the_nearest_declared_state_and_the_default_without_one(): void
    {
        $this->assertSame('curated', $this->state('feature:done'));
        $this->assertSame('curated', $this->state('feature:done.sub'), 'a sub-feature inherits');
        $this->assertSame('curated', $this->state('behaviour:done#pays'), 'a check takes its feature');
        $this->assertSame('draft', $this->state('feature:rough'), 'nothing declared: the product default');
        $this->assertSame('paused', $this->state('behaviour:held#pays'));
        $this->assertSame('Overhaul coming', QaUnit::query()->where('key', 'behaviour:held#pays')->sole()->curation()['note']);
    }

    public function test_a_suite_is_curated_only_when_every_feature_is(): void
    {
        $this->assertSame('draft', $this->state('suite:s'));

        QaUnit::query()->whereIn('key', ['feature:rough', 'feature:held'])->update(['detail' => json_encode(['curation' => 'curated'])]);
        $this->assertSame('curated', $this->state('suite:s'));
    }

    public function test_draft_and_paused_are_refused_and_curated_is_claimed(): void
    {
        $claims = app(ClaimService::class);
        $this->assertSame('behaviour:done#pays', $claims->claim('behaviour:done#pays', 't1')->unit_key);

        foreach (['behaviour:rough#pays' => 'still a first draft', 'behaviour:held#pays' => 'paused: Overhaul coming'] as $key => $says) {
            try {
                $claims->claim($key, 't1');
                $this->fail("{$key} must be refused");
            } catch (RegisterRefused $e) {
                $this->assertStringContainsString($says, $e->getMessage());
            }
        }
    }

    public function test_an_approved_generated_check_is_claimable_under_a_draft_feature(): void
    {
        $this->node('gen:ok', QaUnit::LEVEL_UNIT, 'feature:rough', 'suite:s', 'feature:rough', [],
            ['source' => QaUnit::SOURCE_GENERATED, 'review_state' => QaUnit::REVIEW_APPROVED, 'work_session_id' => 'w1']);

        $this->assertSame('gen:ok', app(ClaimService::class)->claim('gen:ok', 't1')->unit_key);
    }

    public function test_the_kit_default_keeps_a_product_that_declares_nothing_unchanged(): void
    {
        config(['qa-kit.curation.default' => 'curated']);

        $this->assertSame('curated', $this->state('feature:rough'));
    }
}
