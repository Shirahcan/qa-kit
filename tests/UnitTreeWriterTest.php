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
