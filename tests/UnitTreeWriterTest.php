<?php

namespace Shirahcan\QaKit\Tests;

use Shirahcan\QaKit\Extract\ExtractedUnit;
use Shirahcan\QaKit\Extract\UnitExtractor;
use Shirahcan\QaKit\Extract\UnitTreeWriter;
use Shirahcan\QaKit\Models\QaCoverage;
use Shirahcan\QaKit\Models\QaScenario;
use Shirahcan\QaKit\Models\QaUnit;

class UnitTreeWriterTest extends RegisterTestCase
{
    private function source(array $units, bool $throws = false): UnitExtractor
    {
        return new class($units, $throws) implements UnitExtractor
        {
            public function __construct(private array $units, private bool $throws) {}

            public function source(): string
            {
                return 'fake';
            }

            public function extract(): iterable
            {
                foreach ($this->units as $u) {
                    yield $u;
                }
                if ($this->throws) {
                    throw new \RuntimeException('could not read the source');
                }
            }
        };
    }

    private function units(string $rule = 'required'): array
    {
        return [
            ExtractedUnit::unit('route:POST x', 'route', 'Post x'),
            ExtractedUnit::atomic('route:POST x', 'field:email', 'field', 'email', ['rules' => $rule]),
            ExtractedUnit::atomic('route:POST x', 'refuse:422', 'refusal', '422'),
        ];
    }

    public function test_rewording_a_title_keeps_its_pass_and_an_old_fingerprint_reads_unchanged(): void
    {
        $writer = new UnitTreeWriter;
        $writer->write($this->source($this->units()));
        QaCoverage::create(['unit_key' => 'route:POST x#field:email', 'phase' => 'dev', 'stale' => false]);

        $reworded = array_map(fn (ExtractedUnit $u) => $u->key === 'route:POST x#field:email'
            ? ExtractedUnit::atomic('route:POST x', 'field:email', 'field', 'The email must be a real address', ['rules' => 'required']) : $u, $this->units());
        $this->assertSame(3, $writer->write($this->source($reworded))->total('unchanged'));
        $this->assertFalse(QaCoverage::query()->where('unit_key', 'route:POST x#field:email')->first()->stale);
        $this->assertSame('The email must be a real address', QaUnit::query()->where('key', 'route:POST x#field:email')->value('title'));

        // A row written by v0.6.1 (title + detail) is unchanged when only its title moves.
        $old = $this->units()[2];
        QaUnit::query()->where('key', $old->key)->update(['fingerprint' => $old->legacyFingerprint()]);
        $this->assertSame(3, $writer->write($this->source($reworded))->total('unchanged'));
    }

    public function test_add_then_unchanged_then_changed_marks_stale_then_retires_and_flags_scenarios(): void
    {
        $writer = new UnitTreeWriter;
        $this->assertSame(3, $writer->write($this->source($this->units()))->total('added'));
        $this->assertSame(3, $writer->write($this->source($this->units()))->total('unchanged'));

        QaCoverage::create(['unit_key' => 'route:POST x#field:email', 'stale' => false]);
        $heard = [];
        \Illuminate\Support\Facades\Event::listen(\Shirahcan\QaKit\Events\CoverageWentStale::class, function ($e) use (&$heard) {
            $heard[] = $e->unitKeys;
        });
        $changed = $writer->write($this->source($this->units('required|email')));
        $this->assertSame(1, $changed->total('changed'));
        $this->assertTrue(QaCoverage::query()->where('unit_key', 'route:POST x#field:email')->where('phase', 'dev')->first()->stale, 'the code moved since it passed');
        // v0.55.2: said once, after the write, naming what went stale.
        $this->assertCount(1, $heard);
        $this->assertContains('route:POST x#field:email', $heard[0]);

        $s = QaScenario::create(['key' => 'S', 'title' => 's', 'status' => 'approved', 'origin' => 'human']);
        $s->revise(['a'], ['b'], null, null, ['route:POST x#refuse:422']);
        $gone = $writer->write($this->source(array_slice($this->units('required|email'), 0, 2)));
        $this->assertSame(1, $gone->total('retired'));
        $this->assertNotNull(QaUnit::where('key', 'route:POST x#refuse:422')->value('retired_at'));
        $this->assertTrue($s->fresh()->needs_review);

        $back = $writer->write($this->source($this->units('required|email')));
        $this->assertSame(1, $back->total('restored'));
    }

    /** v0.75.2: Portify's deploy waits for this write, and 17,000 unchanged units were rewritten on every one. */
    public function test_reading_the_same_code_again_writes_nothing_and_keeps_the_mapped_place_and_the_products_words(): void
    {
        $units = [
            ExtractedUnit::unit('route:POST x', 'route', 'Post x', ['uri' => 'x', 'method' => 'POST']),
            ExtractedUnit::atomic('route:POST x', 'field:email', 'field', 'email', ['rules' => 'required']),
        ];
        $writer = (new UnitTreeWriter)->dressWith(function (QaUnit $row) {
            if ($row->level === QaUnit::LEVEL_UNIT) {
                $row->title = 'Plain: '.$row->title;
            }
        });
        $writer->write($this->source($units));
        app(\Shirahcan\QaKit\Extract\AreaMapper::class)->map();
        // As MySQL hands it back: the same detail with its keys in another order.
        QaUnit::query()->where('key', 'route:POST x')->update(['detail' => json_encode(['method' => 'POST', 'uri' => 'x'])]);
        $place = QaUnit::query()->where('key', 'route:POST x')->value('parent_key');

        $writes = [];
        \Illuminate\Support\Facades\DB::listen(function ($q) use (&$writes) {
            if (! str_starts_with($q->sql, 'select')) {
                $writes[] = $q->sql;
            }
        });
        $this->assertSame(2, $writer->write($this->source($units))->total('unchanged'));
        $this->assertSame([], $writes, 'unchanged code writes nothing');
        app(\Shirahcan\QaKit\Extract\AreaMapper::class)->map();
        $this->assertSame([], array_values(array_filter($writes, fn ($sql) => ! str_contains($sql, 'retired_at'))), 'a unit in its place is not filed again');

        $row = QaUnit::query()->where('key', 'route:POST x')->first();
        $this->assertSame('feature:unsorted.fake', $place);
        $this->assertSame([$place, 'Plain: Post x'], [$row->parent_key, $row->title]);
    }

    public function test_an_atomic_added_under_a_settled_unit_is_filed_with_it(): void
    {
        $writer = new UnitTreeWriter;
        $writer->write($this->source(array_slice($this->units(), 0, 2)));
        app(\Shirahcan\QaKit\Extract\AreaMapper::class)->map();
        $writer->write($this->source($this->units()));
        app(\Shirahcan\QaKit\Extract\AreaMapper::class)->map();
        $this->assertSame('feature:unsorted.fake', QaUnit::query()->where('key', 'route:POST x#refuse:422')->value('feature_key'));
    }

    public function test_an_extractor_that_fails_part_way_retires_nothing(): void
    {
        $writer = new UnitTreeWriter;
        $writer->write($this->source($this->units()));

        try {
            $writer->write($this->source(array_slice($this->units(), 0, 1), throws: true));
            $this->fail('the failure must surface');
        } catch (\RuntimeException) {
        }

        $this->assertSame(0, QaUnit::query()->whereNotNull('retired_at')->count());
    }

    public function test_an_extractor_cannot_invent_suites_or_orphan_atomics(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        new ExtractedUnit('suite:x', QaUnit::LEVEL_SUITE, 'suite', 'x');
    }
}
