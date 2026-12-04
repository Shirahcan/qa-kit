<?php

namespace Shirahcan\QaKit\Tests;

use Shirahcan\QaKit\Extract\AreaMapper;
use Shirahcan\QaKit\Extract\ExtractedUnit;
use Shirahcan\QaKit\Extract\MapNode;
use Shirahcan\QaKit\Extract\MapWriter;
use Shirahcan\QaKit\Extract\UnitExtractor;
use Shirahcan\QaKit\Extract\UnitTreeWriter;
use Shirahcan\QaKit\Models\QaAreaRule;
use Shirahcan\QaKit\Models\QaClaim;
use Shirahcan\QaKit\Models\QaUnit;
use Shirahcan\QaKit\Register\ClaimExpiry;
use Shirahcan\QaKit\Register\ClaimService;
use Shirahcan\QaKit\Register\CoverageCalculator;
use Shirahcan\QaKit\Register\MapEditor;
use Shirahcan\QaKit\Register\RegisterRefused;

/** The register as a product map (v0.7.0): areas, nested features, descriptions, audiences, an admin's edits. */
class ProductMapTest extends RegisterTestCase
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
    }

    /** @return list<MapNode> */
    private function map(string $callsWords = 'Booking, holding and following up every call.'): array
    {
        return [
            new MapNode('suite:calls', QaUnit::LEVEL_SUITE, 'Calls and calendar', null, $callsWords, ['client', 'consultant']),
            new MapNode('feature:calls.booking', QaUnit::LEVEL_FEATURE, 'Booking a call', 'suite:calls', 'A client picks a time.', ['client']),
            new MapNode('feature:calls.booking.first', QaUnit::LEVEL_FEATURE, 'The first call', 'feature:calls.booking', 'Before any work starts.', ['client', 'consultant']),
            new MapNode('feature:calls.empty', QaUnit::LEVEL_FEATURE, 'Reminders', 'suite:calls', 'Both sides are reminded.', ['client']),
        ];
    }

    private function code(): UnitExtractor
    {
        return new class implements UnitExtractor
        {
            public function source(): string
            {
                return 'pages';
            }

            public function extract(): iterable
            {
                yield ExtractedUnit::unit('page:/client/book', 'page', 'Book a call')->described('Where a client picks a time.', ['client']);
                yield ExtractedUnit::atomic('page:/client/book', 'loads', 'page_state', 'It opens');
            }
        };
    }

    private function seedAndMap(): void
    {
        app(MapWriter::class)->write('map', $this->map());
        app(UnitTreeWriter::class)->write($this->code());
        QaAreaRule::create(['match_type' => QaAreaRule::MATCH_KEY_PREFIX, 'pattern' => 'page:/client/book', 'suite_key' => 'ignored',
            'suite_title' => 'ignored', 'feature_key' => 'feature:calls.booking.first', 'feature_title' => 'ignored', 'position' => 1]);
        app(AreaMapper::class)->map();
    }

    public function test_map_nodes_carry_words_audiences_and_nest(): void
    {
        $this->seedAndMap();

        $first = QaUnit::query()->where('key', 'feature:calls.booking.first')->first();
        $this->assertSame('feature:calls.booking', $first->parent_key);
        $this->assertSame('suite:calls', $first->suite_key);
        $this->assertSame(['client', 'consultant'], $first->audiences);
        $this->assertSame('Before any work starts.', $first->description);

        $page = QaUnit::query()->where('key', 'page:/client/book')->first();
        $this->assertSame('feature:calls.booking.first', $page->feature_key);
        $this->assertSame('suite:calls', $page->suite_key, 'a unit filed under a map feature takes the map\'s area, not the rule\'s');
        $this->assertSame('Where a client picks a time.', $page->description);
        $this->assertNull(QaUnit::query()->where('key', 'ignored')->first(), 'the mapper never invents an area for a map feature');

        // A map feature with nothing under it yet stays visible (a gap the map shows).
        $this->assertNull(QaUnit::query()->where('key', 'feature:calls.empty')->value('retired_at'));
    }

    public function test_a_feature_counts_and_claims_through_its_sub_features(): void
    {
        $this->seedAndMap();

        $this->assertSame(1, app(CoverageCalculator::class)->for('feature:calls.booking')['total']);
        $this->assertSame(1, app(CoverageCalculator::class)->for('suite:calls')['total']);

        app(ClaimService::class)->claim('feature:calls.booking', 'dev-1');
        $this->expectException(RegisterRefused::class);
        app(ClaimService::class)->claim('page:/client/book', 'dev-2');
    }

    public function test_an_admins_edit_survives_a_reseed_and_a_reextract(): void
    {
        $this->seedAndMap();
        $editor = app(MapEditor::class);
        $editor->rename('feature:calls.booking', 'Booking any call', 'admin-1');
        $editor->describe('page:/client/book', 'The booking page.', 'admin-1');
        $editor->move('page:/client/book', 'feature:calls.empty', 'admin-1');

        app(MapWriter::class)->write('map', $this->map('New words for the area.'));
        app(UnitTreeWriter::class)->write($this->code());
        app(AreaMapper::class)->map();

        $this->assertSame('Booking any call', QaUnit::query()->where('key', 'feature:calls.booking')->value('title'));
        $this->assertSame('New words for the area.', QaUnit::query()->where('key', 'suite:calls')->value('description'));
        $page = QaUnit::query()->where('key', 'page:/client/book')->first();
        $this->assertSame('The booking page.', $page->description);
        $this->assertSame('feature:calls.empty', $page->parent_key);
        $this->assertSame('feature:calls.empty', $page->feature_key);
        $this->assertSame('feature:calls.empty', QaUnit::query()->where('key', 'page:/client/book#loads')->value('feature_key'));
    }

    public function test_admin_add_retire_and_refusals(): void
    {
        $this->seedAndMap();
        $editor = app(MapEditor::class);

        $added = $editor->add('suite:calls', 'Rescheduling', 'Moving a call to another time.', ['client'], 'admin-1');
        $this->assertSame('suite:calls', $added->suite_key);
        app(MapWriter::class)->write('map', $this->map());
        $this->assertNull($added->refresh()->retired_at, 'a re-seed never retires what an admin added');

        $editor->retire('feature:calls.empty', 'admin-1');
        app(MapWriter::class)->write('map', $this->map());
        $this->assertNotNull(QaUnit::query()->where('key', 'feature:calls.empty')->value('retired_at'), 'an admin\'s retire sticks');

        foreach ([
            fn () => $editor->retire('feature:calls.booking', 'admin-1'),
            fn () => $editor->move('feature:calls.booking', 'feature:calls.booking.first', 'admin-1'),
            fn () => $editor->describe('feature:calls.booking', '  ', 'admin-1'),
            fn () => $editor->setAudiences('feature:calls.booking', ['robot'], 'admin-1'),
        ] as $refused) {
            try {
                $refused();
                $this->fail('expected a refusal');
            } catch (RegisterRefused) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_a_fallback_rule_files_under_a_map_area_without_rewording_it(): void
    {
        app(MapWriter::class)->write('map', array_merge($this->map(), [
            new MapNode('suite:unmapped', QaUnit::LEVEL_SUITE, 'Not yet on the map', null, 'Code no map feature covers yet.', ['admin']),
        ]));
        app(UnitTreeWriter::class)->write($this->code());
        QaAreaRule::create(['match_type' => QaAreaRule::MATCH_SOURCE, 'pattern' => 'pages', 'suite_key' => 'suite:unmapped',
            'suite_title' => 'Something else', 'feature_key' => 'feature:old.pages', 'feature_title' => 'Old pages', 'position' => 900]);
        app(AreaMapper::class)->map();

        $area = QaUnit::query()->where('key', 'suite:unmapped')->first();
        $this->assertSame('Not yet on the map', $area->title);
        $this->assertSame('map', $area->source);
        $this->assertSame('suite:unmapped', QaUnit::query()->where('key', 'feature:old.pages')->value('parent_key'));
    }

    public function test_a_cover_matches_any_parameter_name(): void
    {
        $this->assertSame('api/v1/consultant/cases/{}/lmia/{}', AreaMapper::anyParam('api/v1/consultant/cases/{case}/lmia/{lmiaId}'));
        $this->assertSame('/client/cases/[]/journey', AreaMapper::anyParam('/client/cases/[id]/journey'));
        $this->assertSame('page:/client/cases/[]', AreaMapper::anyParam('page:/client/cases/[caseId]'));
        $this->assertTrue(AreaMapper::underPath('/c/abc', '/c'));
        $this->assertTrue(AreaMapper::underPath('/c', '/c'));
        $this->assertFalse(AreaMapper::underPath('/client/cases', '/c'));
        $this->assertFalse(AreaMapper::underPath('api/v1/cases/{}/lmia-tracker', 'api/v1/cases/{}/lmia'));
        $this->assertTrue(AreaMapper::underPath('api/v1/client/cases/x', 'api/v1/client/'));
        // `$` is that one path only (v0.27.0).
        $this->assertTrue(AreaMapper::underPath('/employer', '/employer$'));
        $this->assertFalse(AreaMapper::underPath('/employer/cases', '/employer$'));
        $this->assertTrue(AreaMapper::underPath('/', '/$'));
        $this->assertFalse(AreaMapper::underPath('/team', '/$'));
        $this->assertTrue(AreaMapper::underPath(AreaMapper::anyParam('api/v1/cases/{case}'), AreaMapper::anyParam('api/v1/cases/{}$')));
        $this->assertFalse(AreaMapper::underPath('api/v1/cases/{}/tasks', 'api/v1/cases/{}$'));
    }

    public function test_a_map_node_needs_a_description_and_a_known_audience(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        new MapNode('feature:x', QaUnit::LEVEL_FEATURE, 'X', 'suite:calls', '', ['client']);
    }

    public function test_a_map_dropping_an_edited_node_keeps_it(): void
    {
        $this->seedAndMap();
        app(MapEditor::class)->rename('feature:calls.empty', 'Call reminders', 'admin-1');
        app(MapWriter::class)->write('map', array_slice($this->map(), 0, 3));

        $row = QaUnit::query()->where('key', 'feature:calls.empty')->first();
        $this->assertNull($row->retired_at);
        $this->assertTrue($row->detail['seed_dropped']);
        $this->assertSame(0, QaClaim::query()->count());
    }
}
