<?php

namespace Shirahcan\QaKit\Extract;

use Illuminate\Support\Facades\DB;
use Shirahcan\QaKit\Models\QaCoverage;
use Shirahcan\QaKit\Models\QaScenario;
use Shirahcan\QaKit\Models\QaUnit;

/**
 * Writes what the extractors read into `qa_units`, per source:
 * - a new key is added; a known key whose fingerprint changed is updated and its coverage marked STALE (the code moved
 *   since it last passed);
 * - a key this source no longer yields is retired, and the scenarios that cover it are flagged for review;
 * - a retired key that comes back is restored.
 * Suite and feature are left to {@see AreaMapper}.
 */
class UnitTreeWriter
{
    /** @var list<string> every unit whose coverage this write marked stale (v0.55.2) */
    private array $staled = [];

    /** @var (\Closure(QaUnit): void)|null */
    private ?\Closure $dress = null;

    /**
     * What the product adds to a unit after its code is read (plain words, who it is for, a reason to leave it out of the
     * count), applied to the row BEFORE it is saved. Added afterwards instead, each run would overwrite every such row
     * with the code's bare words and write the product's back: two writes a unit for no change (v0.75.2).
     *
     * @param  (\Closure(QaUnit): void)|null  $dress  changes the row it is given; it never saves it
     */
    public function dressWith(?\Closure $dress): static
    {
        $this->dress = $dress;

        return $this;
    }

    public function write(UnitExtractor ...$extractors): WriteReport
    {
        $report = new WriteReport;
        $this->staled = [];
        foreach ($extractors as $extractor) {
            $this->writeSource($extractor, $report);
        }
        // v0.55.2 (Portify plan flow-tester-passes): said once, after every source is committed, so a product can
        // close the flows built on what changed (and tell their testers).
        if ($this->staled !== [] && function_exists('event')) {
            event(new \Shirahcan\QaKit\Events\CoverageWentStale(array_values(array_unique($this->staled))));
        }

        return $report;
    }

    private function writeSource(UnitExtractor $extractor, WriteReport $report): void
    {
        $source = $extractor->source();
        $seen = [];
        // Read everything FIRST: an extractor that throws part way must not retire what it never got to.
        $units = [];
        foreach ($extractor->extract() as $u) {
            $units[$u->key] = $u;
        }
        $known = QaUnit::query()->where('source', $source)->get()->keyBy('key');

        DB::transaction(function () use ($units, $known, $source, $report, &$seen) {
            foreach ($units as $key => $u) {
                $seen[$key] = true;
                $fingerprint = $u->fingerprint();
                $row = $known->get($key) ?? QaUnit::query()->where('key', $key)->first();
                $attrs = [
                    'parent_key' => $u->parentKey, 'level' => $u->level, 'kind' => $u->kind, 'source' => $source,
                    'title' => mb_substr($u->title, 0, 300), 'detail' => $u->detail, 'fingerprint' => $fingerprint,
                    'excluded_reason' => $u->excludedReason,
                    'description' => $u->description, 'audiences' => $u->audiences === [] ? null : $u->audiences,
                    'spec' => $u->spec, 'builds_on' => $u->buildsOn === [] ? null : $u->buildsOn,
                ];
                if ($row === null) {
                    $row = new QaUnit($attrs + ['key' => $key]);
                    if ($this->dress !== null) {
                        ($this->dress)($row);
                    }
                    $row->save();
                    $report->count($source, 'added');

                    continue;
                }
                $restored = $row->retired_at !== null;
                // A row written before v0.6.2 carries title + detail: it is unchanged if its detail is the same under its OLD title.
                $changed = $row->fingerprint !== $fingerprint && $row->fingerprint !== $u->legacyFingerprint((string) $row->title)
                    // A route that only lost its made-up `generated::` name has not changed (v0.60.4): the switch to
                    // ignoring those names must not stale every unnamed route's passes one last time.
                    && ! self::onlyGeneratedNameDiffers((array) $row->detail, (array) $u->detail);
                // An admin's words and place win over the code's (v0.7.0).
                foreach ((array) $row->edited_fields as $field) {
                    unset($attrs[$field]);
                }
                // The mapper's place stays until the mapper moves it: a unit whose code names no parent is filed by the rules.
                if ($u->level === QaUnit::LEVEL_UNIT && $u->parentKey === null) {
                    unset($attrs['parent_key']);
                }
                // The same fingerprint IS the same detail and spec. MySQL hands JSON back with its keys in another order,
                // which reads as a change and rewrites every row.
                if ($row->fingerprint === $fingerprint) {
                    unset($attrs['detail'], $attrs['spec']);
                }
                $row->fill($attrs + ['retired_at' => null]);
                if ($this->dress !== null) {
                    ($this->dress)($row);
                }
                $row->save();
                if ($changed) {
                    $this->markStale($key);
                }
                $report->count($source, $restored ? 'restored' : ($changed ? 'changed' : 'unchanged'));
            }

            $gone = $known->filter(fn (QaUnit $row) => ! isset($seen[$row->key]) && $row->retired_at === null);
            foreach ($gone as $row) {
                $row->forceFill(['retired_at' => now()])->save();
                $report->count($source, 'retired');
            }
            $this->flagScenarios($gone->pluck('key')->all());
        });
    }

    /** True when two route details differ only in a name Laravel made up (`generated::...`). */
    public static function onlyGeneratedNameDiffers(array $old, array $new): bool
    {
        if (! array_key_exists('name', $old) || ! array_key_exists('name', $new)) {
            return false;
        }
        $old['name'] = RouteExtractor::givenName(is_string($old['name']) ? $old['name'] : null);
        $new['name'] = RouteExtractor::givenName(is_string($new['name']) ? $new['name'] : null);

        return $old == $new;
    }

    private function markStale(string $key): void
    {
        // The unit itself and its atomics (by parent link, never LIKE: `_` and `%` occur in route keys).
        $atomics = QaUnit::query()->where('parent_key', $key)->pluck('key')->all();
        QaCoverage::query()->whereIn('unit_key', array_merge([$key], $atomics))->update(['stale' => true]);
        array_push($this->staled, $key, ...$atomics);
    }

    /** @param  list<string>  $keys */
    private function flagScenarios(array $keys): void
    {
        foreach (array_chunk($keys, 500) as $chunk) {
            $versionIds = DB::table('qa_scenario_units')->whereIn('unit_key', $chunk)->pluck('scenario_version_id');
            if ($versionIds->isEmpty()) {
                continue;
            }
            QaScenario::query()->whereIn('current_version_id', $versionIds)->update(['needs_review' => true]);
        }
    }
}
