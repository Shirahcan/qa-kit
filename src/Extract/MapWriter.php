<?php

namespace Shirahcan\QaKit\Extract;

use Illuminate\Support\Facades\DB;
use Shirahcan\QaKit\Models\QaUnit;

/**
 * Writes the product map (areas, features, sub-features) from a product's seed (v0.7.0). An admin's edit wins: an
 * edited field is never overwritten, and an edited node the seed no longer names is kept and marked `seed_dropped`
 * rather than retired. A node an admin added on the platform has its own source and is never touched here.
 */
class MapWriter
{
    /** @param  iterable<MapNode>  $nodes */
    public function write(string $source, iterable $nodes, ?WriteReport $report = null): WriteReport
    {
        $report ??= new WriteReport;
        $byKey = [];
        foreach ($nodes as $n) {
            if (isset($byKey[$n->key])) {
                throw new \InvalidArgumentException("The map names {$n->key} twice.");
            }
            $byKey[$n->key] = $n;
        }
        foreach ($byKey as $n) {
            if ($n->parentKey !== null && ! isset($byKey[$n->parentKey])) {
                throw new \InvalidArgumentException("{$n->key} sits under {$n->parentKey}, which the map does not name.");
            }
        }
        $suites = [];
        foreach ($byKey as $key => $n) {
            $suites[$key] = $this->suiteOf($n, $byKey);
        }

        DB::transaction(function () use ($source, $byKey, $suites, $report) {
            $known = QaUnit::query()->where('source', $source)->get()->keyBy('key');
            foreach ($byKey as $key => $n) {
                $attrs = [
                    'parent_key' => $n->parentKey, 'level' => $n->level, 'kind' => $n->level, 'source' => $source,
                    'title' => mb_substr($n->title, 0, 300), 'description' => $n->description,
                    'audiences' => $n->audiences === [] ? null : $n->audiences, 'detail' => $n->detail === [] ? null : $n->detail,
                    'fingerprint' => hash('sha256', $n->level."\n".json_encode($n->detail)),
                    'suite_key' => $suites[$key], 'feature_key' => $n->level === QaUnit::LEVEL_FEATURE ? $key : null,
                ];
                $row = $known->get($key) ?? QaUnit::query()->where('key', $key)->first();
                if ($row === null) {
                    QaUnit::create($attrs + ['key' => $key]);
                    $report->count($source, 'added');

                    continue;
                }
                foreach ((array) $row->edited_fields as $field) {
                    unset($attrs[$field]);
                }
                if ($row->edited('retired')) {
                    // An admin retired it on the platform: the seed does not bring it back.
                    $report->count($source, 'unchanged');

                    continue;
                }
                $restored = $row->retired_at !== null;
                $row->fill($attrs + ['retired_at' => null]);
                $changed = $row->isDirty(['title', 'description', 'audiences', 'parent_key', 'detail']);
                $row->save();
                $report->count($source, $restored ? 'restored' : ($changed ? 'changed' : 'unchanged'));
            }

            foreach ($known as $key => $row) {
                if (isset($byKey[$key]) || $row->retired_at !== null || $row->edited('retired')) {
                    continue;
                }
                if ((array) $row->edited_fields !== []) {
                    $row->forceFill(['detail' => array_merge((array) $row->detail, ['seed_dropped' => true])])->save();

                    continue;
                }
                $row->forceFill(['retired_at' => now()])->save();
                $report->count($source, 'retired');
            }
        });

        return $report;
    }

    /** @param  array<string, MapNode>  $byKey */
    private function suiteOf(MapNode $n, array $byKey): string
    {
        $node = $n;
        for ($depth = 0; $node->level !== QaUnit::LEVEL_SUITE && $depth < 10; $depth++) {
            $node = $byKey[$node->parentKey];
        }
        if ($node->level !== QaUnit::LEVEL_SUITE) {
            throw new \InvalidArgumentException("{$n->key} does not sit under an area.");
        }

        return $node->key;
    }
}
