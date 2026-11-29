<?php

namespace Shirahcan\QaKit\Tests;

use Shirahcan\QaKit\Extract\AreaMapper;
use Shirahcan\QaKit\Extract\ExtractedUnit;
use Shirahcan\QaKit\Extract\UnitExtractor;
use Shirahcan\QaKit\Extract\UnitTreeWriter;
use Shirahcan\QaKit\Models\QaAreaRule;
use Shirahcan\QaKit\Models\QaUnit;

class AreaMapperTest extends RegisterTestCase
{
    private function write(array $units): void
    {
        (new UnitTreeWriter)->write(new class($units) implements UnitExtractor
        {
            public function __construct(private array $units) {}

            public function source(): string
            {
                return 'routes';
            }

            public function extract(): iterable
            {
                yield from $this->units;
            }
        });
    }

    public function test_units_and_their_atomics_land_under_the_first_matching_rule_and_the_rest_stay_visible(): void
    {
        $this->write([
            ExtractedUnit::unit('route:POST api/v1/employer/roles', 'route', 'Create a role', ['uri' => 'api/v1/employer/roles']),
            ExtractedUnit::atomic('route:POST api/v1/employer/roles', 'refuse:422', 'refusal', '422'),
            ExtractedUnit::unit('route:POST api/v1/partner/x', 'route', 'Partner x', ['uri' => 'api/v1/partner/x']),
        ]);
        QaAreaRule::create(['match_type' => 'route_prefix', 'pattern' => 'api/v1/employer/', 'suite_key' => 'suite:lmia', 'suite_title' => 'LMIA and employer cases', 'feature_key' => 'feature:lmia.roles', 'feature_title' => 'Roles', 'position' => 10]);
        QaAreaRule::create(['match_type' => 'route_prefix', 'pattern' => 'api/v1/', 'suite_key' => 'suite:general', 'suite_title' => 'Everything else', 'feature_key' => 'feature:general.api', 'feature_title' => 'API', 'position' => 99]);
        QaAreaRule::create(['match_type' => 'route_prefix', 'pattern' => 'api/v1/partner/', 'suite_key' => 'suite:partner', 'suite_title' => 'Partners', 'feature_key' => 'feature:partner', 'feature_title' => 'P', 'position' => 200]);

        $this->assertSame(['mapped' => 2, 'unsorted' => 0], app(AreaMapper::class)->map());

        $atomic = QaUnit::where('key', 'route:POST api/v1/employer/roles#refuse:422')->first();
        $this->assertSame(['suite:lmia', 'feature:lmia.roles'], [$atomic->suite_key, $atomic->feature_key]);
        $this->assertSame('feature:lmia.roles', QaUnit::where('key', 'route:POST api/v1/employer/roles')->value('parent_key'));
        $this->assertSame('suite:general', QaUnit::where('key', 'route:POST api/v1/partner/x')->value('suite_key'), 'position order: the earlier rule wins');
        $this->assertSame(1, (new QaUnit(['key' => 'suite:lmia', 'level' => 'suite']))->atomics()->count());

        // A fallback rule with {1} gives each route family its own feature.
        QaAreaRule::query()->where('pattern', 'api/v1/')->update(['pattern' => 'api/v1/partner/', 'feature_key' => 'feature:partner.{1}', 'feature_title' => 'Partner: {1}', 'position' => 5]);
        app(AreaMapper::class)->map();
        $this->assertSame('feature:partner.x', QaUnit::where('key', 'route:POST api/v1/partner/x')->value('feature_key'));
        $this->assertSame('Partner: x', QaUnit::where('key', 'feature:partner.x')->value('title'));

        // A source rule groups path-less units by the hint each one carries.
        (new UnitTreeWriter)->write(new class implements UnitExtractor
        {
            public function source(): string
            {
                return 'emails';
            }

            public function extract(): iterable
            {
                yield ExtractedUnit::unit('email:receipt', 'email', 'Receipt', ['feature_hint' => 'Payments and receipts']);
            }
        });
        QaAreaRule::create(['match_type' => 'source', 'pattern' => 'emails', 'suite_key' => 'suite:emails', 'suite_title' => 'Emails', 'feature_key' => 'feature:emails.{1}', 'feature_title' => 'Emails: {1}', 'position' => 1]);
        app(AreaMapper::class)->map();
        $this->assertSame('feature:emails.payments-and-receipts', QaUnit::where('key', 'email:receipt')->value('feature_key'));
        $this->assertSame('Emails: Payments and receipts', QaUnit::where('key', 'feature:emails.payments-and-receipts')->value('title'));

        QaAreaRule::query()->delete();
        $this->assertSame(['mapped' => 0, 'unsorted' => 3], app(AreaMapper::class)->map());
        $this->assertSame(AreaMapper::UNSORTED, QaUnit::where('key', 'route:POST api/v1/partner/x')->value('suite_key'));
        $this->assertNotNull(QaUnit::where('key', 'suite:lmia')->value('retired_at'), 'an empty suite retires');
    }
}
