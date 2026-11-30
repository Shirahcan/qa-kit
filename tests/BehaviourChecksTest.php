<?php

namespace Shirahcan\QaKit\Tests;

use Shirahcan\QaKit\Extract\ExtractedUnit;
use Shirahcan\QaKit\Extract\UnitExtractor;
use Shirahcan\QaKit\Extract\UnitTreeWriter;
use Shirahcan\QaKit\Models\QaCoverage;
use Shirahcan\QaKit\Models\QaUnit;
use Shirahcan\QaKit\Register\BuildsOnOrder;

class BehaviourChecksTest extends RegisterTestCase
{
    /** @param  list<ExtractedUnit>  $units */
    private function extractor(array $units): UnitExtractor
    {
        return new class($units) implements UnitExtractor
        {
            public function __construct(private array $units) {}

            public function source(): string
            {
                return 'behaviour';
            }

            public function extract(): iterable
            {
                return $this->units;
            }
        };
    }

    private function check(string $suffix, array $spec, array $buildsOn = []): ExtractedUnit
    {
        return ExtractedUnit::atomic('behaviour:finance.instalments', $suffix, QaUnit::KIND_BEHAVIOUR, ucfirst($suffix))
            ->specified($spec, $buildsOn);
    }

    public function test_a_spec_and_what_it_builds_on_are_written_and_read_back(): void
    {
        $spec = ['start' => [['what' => 'A marketplace client', 'state' => 'case at the payment step']], 'where' => ['page:/client/cases/[id]'],
            'do' => ['Press Request instalment'], 'expect' => [['kind' => 'http', 'text' => 'The request succeeds']]];
        (new UnitTreeWriter)->write($this->extractor([
            ExtractedUnit::unit('behaviour:finance.instalments', 'behaviour_group', 'Instalments'),
            $this->check('request', $spec),
            $this->check('approved', $spec, ['behaviour:finance.instalments#request']),
        ]));

        $row = QaUnit::query()->where('key', 'behaviour:finance.instalments#approved')->firstOrFail();
        $this->assertTrue($row->isBehaviour());
        $this->assertSame($spec, $row->spec);
        $this->assertSame(['behaviour:finance.instalments#request'], $row->builds_on);
        $this->assertNull(QaUnit::query()->where('key', 'behaviour:finance.instalments#request')->value('builds_on'));
    }

    public function test_changing_a_spec_marks_old_passes_stale_but_an_admins_spec_survives(): void
    {
        $spec = ['do' => ['Press Request instalment'], 'expect' => [['kind' => 'http', 'text' => 'It succeeds']]];
        $group = ExtractedUnit::unit('behaviour:finance.instalments', 'behaviour_group', 'Instalments');
        $writer = new UnitTreeWriter;
        $writer->write($this->extractor([$group, $this->check('request', $spec)]));
        QaCoverage::query()->create(['unit_key' => 'behaviour:finance.instalments#request', 'phase' => 'dev', 'stale' => false]);

        $changed = $spec + ['start' => [['what' => 'A BYO client', 'state' => 'unpaid']]];
        $writer->write($this->extractor([$group, $this->check('request', $changed)]));
        $this->assertTrue((bool) QaCoverage::query()->where('unit_key', 'behaviour:finance.instalments#request')->value('stale'));

        $row = QaUnit::query()->where('key', 'behaviour:finance.instalments#request')->firstOrFail();
        $row->forceFill(['spec' => ['do' => ['The admin\'s own words']], 'edited_fields' => ['spec']])->save();
        $writer->write($this->extractor([$group, $this->check('request', $spec)]));
        $this->assertSame(['do' => ['The admin\'s own words']], $row->fresh()->spec);
    }

    public function test_checks_run_after_what_they_build_on_and_a_circle_is_refused(): void
    {
        $order = BuildsOnOrder::order([
            'second-paid' => ['first-paid'],
            'approved' => ['request'],
            'first-paid' => ['approved'],
            'request' => [],
            'rejected' => ['request', 'elsewhere#outside'],
        ]);
        $this->assertSame(['request', 'approved', 'first-paid', 'second-paid', 'rejected'], $order);
        $this->assertSame(['approved', 'rejected', 'first-paid', 'second-paid'],
            BuildsOnOrder::dependants('request', ['request' => [], 'approved' => ['request'], 'rejected' => ['request'], 'first-paid' => ['approved'], 'second-paid' => ['first-paid']]));

        $this->expectExceptionMessage('in a circle: a -> b -> a');
        BuildsOnOrder::order(['a' => ['b'], 'b' => ['a']]);
    }
}
