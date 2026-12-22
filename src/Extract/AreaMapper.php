<?php

namespace Shirahcan\QaKit\Extract;

use Illuminate\Support\Facades\DB;
use Shirahcan\QaKit\Models\QaAreaRule;
use Shirahcan\QaKit\Models\QaUnit;

/**
 * Puts every live unit (and its atomic units) under a suite and a feature, from `qa_area_rules` in position order:
 * - `route_prefix`: the unit's `detail.uri` starts with the pattern;
 * - `page_prefix`: the unit's `detail.route` starts with the pattern;
 * - `source`: the unit came from that extractor;
 * - `key_prefix`: the unit's key starts with the pattern.
 * A rule may point at a feature of the product map (v0.7.0): the map owns that feature's words and area, so the mapper
 * only files units under it, and never retires it. A unit an admin moved stays where they put it.
 * The first match wins. A unit no rule takes goes to the suite `suite:unsorted` (feature by source), so it is VISIBLE
 * and an admin can add the rule, rather than silently missing from every suite.
 */
class AreaMapper
{
    public const UNSORTED = 'suite:unsorted';

    /** @var array<string, QaUnit|null> map features already looked up in this run */
    private array $mapNodes = [];

    /** @return array{mapped: int, unsorted: int} */
    public function map(): array
    {
        $rules = QaAreaRule::query()->orderBy('position')->orderBy('pattern')->get();
        $mapped = 0;
        $unsorted = 0;

        DB::transaction(function () use ($rules, &$mapped, &$unsorted) {
            QaUnit::query()->live()->where('level', QaUnit::LEVEL_UNIT)->orderBy('key')->chunk(500, function ($units) use ($rules, &$mapped, &$unsorted) {
                // Where each unit's atomics sit now, so a unit already in its place costs no write (v0.75.2).
                $below = QaUnit::query()->whereIn('parent_key', $units->pluck('key'))->distinct()
                    ->get(['parent_key', 'suite_key', 'feature_key'])->groupBy('parent_key');
                foreach ($units as $unit) {
                    if ($unit->edited('parent_key') && $this->placeUnderAdminChoice($unit)) {
                        $mapped++;

                        continue;
                    }
                    $rule = $rules->first(fn (QaAreaRule $r) => $this->matches($r, $unit));
                    [$suite, $suiteTitle, $feature, $featureTitle] = $rule
                        ? [$rule->suite_key, $rule->suite_title, ...$this->feature($rule, $unit)]
                        : [self::UNSORTED, 'Not yet sorted', 'feature:unsorted.'.$unit->source, 'Not yet sorted: '.$unit->source];
                    $rule ? $mapped++ : $unsorted++;
                    $mapFeature = $this->mapNode($feature);
                    if ($mapFeature !== null) {
                        $suite = (string) $mapFeature->suite_key;
                    } else {
                        $this->node($suite, QaUnit::LEVEL_SUITE, null, $suiteTitle, $suite, null);
                        $this->node($feature, QaUnit::LEVEL_FEATURE, $suite, $featureTitle, $suite, $feature);
                    }
                    $settled = collect([$unit])->concat($below->get($unit->key, []))
                        ->every(fn (QaUnit $u) => $u->suite_key === $suite && $u->feature_key === $feature);
                    if (! $settled) {
                        QaUnit::query()->where('key', $unit->key)->orWhere('parent_key', $unit->key)
                            ->update(['suite_key' => $suite, 'feature_key' => $feature]);
                    }
                    if ($unit->parent_key !== $feature) {
                        QaUnit::query()->where('key', $unit->key)->update(['parent_key' => $feature]);
                    }
                }
            });

            // A feature or suite no live unit sits under any more (its rule changed, its units retired) retires too.
            // Only the mapper's OWN nodes: a map feature with no units is a gap the map shows, not something to hide.
            $usedFeatures = QaUnit::query()->live()->where('level', QaUnit::LEVEL_UNIT)->distinct()->pluck('feature_key')->filter()->all();
            QaUnit::query()->live()->where('source', 'areas')->where('level', QaUnit::LEVEL_FEATURE)->whereNotIn('key', $usedFeatures)->update(['retired_at' => now()]);
            $usedSuites = QaUnit::query()->live()->where('level', QaUnit::LEVEL_FEATURE)->distinct()->pluck('suite_key')->filter()->all();
            QaUnit::query()->live()->where('source', 'areas')->where('level', QaUnit::LEVEL_SUITE)->whereNotIn('key', $usedSuites)->update(['retired_at' => now()]);
        });

        return ['mapped' => $mapped, 'unsorted' => $unsorted];
    }

    /**
     * The feature a rule gives a unit. A feature key or title containing `{1}` takes the first real path segment after
     * the rule's prefix (a `{param}` segment is skipped), so one fallback rule per role still yields meaningful features:
     * `api/v1/consultant/` + `feature:consultant.{1}` puts `api/v1/consultant/cases/{id}/notes` in `feature:consultant.cases`.
     *
     * @return array{0: string, 1: string}
     */
    private function feature(QaAreaRule $rule, QaUnit $unit): array
    {
        if (! str_contains($rule->feature_key, '{1}') && ! str_contains($rule->feature_title, '{1}')) {
            return [$rule->feature_key, $rule->feature_title];
        }
        $detail = (array) $unit->detail;
        if ($rule->match_type === QaAreaRule::MATCH_SOURCE) {
            // A unit with no path names its own grouping (an email's category, a gate's group) as `feature_hint`.
            $hint = trim((string) ($detail['feature_hint'] ?? '')) ?: 'other';
            $slug = strtolower(trim(preg_replace('/[^a-z0-9]+/i', '-', $hint), '-')) ?: 'other';

            return [str_replace('{1}', $slug, $rule->feature_key), str_replace('{1}', $hint, $rule->feature_title)];
        }
        $path = (string) ($detail['uri'] ?? $detail['route'] ?? '');
        $rest = str_starts_with($path, $rule->pattern) ? substr($path, strlen($rule->pattern)) : '';
        $segment = 'other';
        foreach (explode('/', trim($rest, '/')) as $part) {
            if ($part !== '' && ! str_starts_with($part, '{') && ! str_starts_with($part, '[')) {
                $segment = $part;
                break;
            }
        }

        return [str_replace('{1}', $segment, $rule->feature_key), str_replace('{1}', str_replace(['-', '_'], ' ', $segment), $rule->feature_title)];
    }

    private function matches(QaAreaRule $rule, QaUnit $unit): bool
    {
        $detail = (array) $unit->detail;

        $pattern = self::anyParam($rule->pattern);

        return match ($rule->match_type) {
            QaAreaRule::MATCH_ROUTE_PREFIX => isset($detail['uri']) && self::underPath(self::anyParam((string) $detail['uri']), $pattern),
            QaAreaRule::MATCH_PAGE_PREFIX => isset($detail['route']) && self::underPath(self::anyParam((string) $detail['route']), $pattern),
            QaAreaRule::MATCH_SOURCE => $unit->source === $rule->pattern,
            QaAreaRule::MATCH_KEY_PREFIX => str_starts_with(self::anyParam($unit->key), $pattern),
            default => false,
        };
    }

    /**
     * A path is under a pattern when it IS the pattern or continues it with a `/`: `/c` covers `/c/x` but never `/client`,
     * and `api/.../lmia` never takes `api/.../lmia-tracker` (v0.7.3). A pattern ending in `/` keeps meaning "below this".
     */
    public static function underPath(string $path, string $pattern): bool
    {
        // A pattern ending in `$` is that one path only (v0.27.0): `/employer$` is the employer home page, never the
        // pages below it, so a map can home a parent page without hiding every unmapped page under it.
        if (str_ends_with($pattern, '$')) {
            return $path === substr($pattern, 0, -1);
        }
        if ($pattern === '' || str_ends_with($pattern, '/')) {
            return str_starts_with($path, $pattern);
        }

        return $path === $pattern || str_starts_with($path, $pattern.'/');
    }

    /**
     * Paths name their parameters differently (`{case}`, `{caseId}`, `[id]`), so a rule compares them with every
     * parameter blanked: `api/v1/consultant/cases/{}/lmia` and `/client/cases/[]/journey` match any name (v0.7.2).
     */
    public static function anyParam(string $path): string
    {
        return (string) preg_replace(['/\{[^}\/]*\}/', '/\[[^\]\/]*\]/'], ['{}', '[]'], $path);
    }

    /** A live feature some other writer owns (the product map, or an admin): the mapper files units under it only. */
    private function mapNode(string $key): ?QaUnit
    {
        if (! array_key_exists($key, $this->mapNodes)) {
            $this->mapNodes[$key] = QaUnit::query()->live()->where('key', $key)->where('level', QaUnit::LEVEL_FEATURE)->where('source', '!=', 'areas')->first();
        }

        return $this->mapNodes[$key];
    }

    /** A unit an admin moved: keep it under the feature they chose while that feature lives. */
    private function placeUnderAdminChoice(QaUnit $unit): bool
    {
        $feature = QaUnit::query()->live()->where('key', $unit->parent_key)->where('level', QaUnit::LEVEL_FEATURE)->first();
        if ($feature === null) {
            return false;
        }
        QaUnit::query()->where('key', $unit->key)->orWhere('parent_key', $unit->key)
            ->update(['suite_key' => $feature->suite_key, 'feature_key' => $feature->key]);

        return true;
    }

    private function node(string $key, string $level, ?string $parent, string $title, string $suite, ?string $feature): void
    {
        $row = QaUnit::query()->where('key', $key)->first();
        if ($row !== null && $row->source !== 'areas') {
            // The product map (or an admin) owns this node's words: a fallback rule only files units under it.
            return;
        }
        $attrs = ['level' => $level, 'parent_key' => $parent, 'kind' => $level, 'source' => 'areas', 'title' => $title,
            'fingerprint' => hash('sha256', $title), 'suite_key' => $suite, 'feature_key' => $feature, 'retired_at' => null];
        $row ? $row->fill($attrs)->save() : QaUnit::create($attrs + ['key' => $key]);
    }
}
