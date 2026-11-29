<?php

namespace Shirahcan\QaKit\Extract;

use Illuminate\Support\Facades\DB;
use Shirahcan\QaKit\Models\QaAreaRule;
use Shirahcan\QaKit\Models\QaUnit;

/**
 * Puts every live unit (and its atomic units) under a suite and a feature, from `qa_area_rules` in position order:
 * - `route_prefix`: the unit's `detail.uri` starts with the pattern;
 * - `page_prefix`: the unit's `detail.route` starts with the pattern;
 * - `source`: the unit came from that extractor.
 * The first match wins. A unit no rule takes goes to the suite `suite:unsorted` (feature by source), so it is VISIBLE
 * and an admin can add the rule, rather than silently missing from every suite.
 */
class AreaMapper
{
    public const UNSORTED = 'suite:unsorted';

    /** @return array{mapped: int, unsorted: int} */
    public function map(): array
    {
        $rules = QaAreaRule::query()->orderBy('position')->orderBy('pattern')->get();
        $mapped = 0;
        $unsorted = 0;

        DB::transaction(function () use ($rules, &$mapped, &$unsorted) {
            QaUnit::query()->live()->where('level', QaUnit::LEVEL_UNIT)->orderBy('key')->chunk(500, function ($units) use ($rules, &$mapped, &$unsorted) {
                foreach ($units as $unit) {
                    $rule = $rules->first(fn (QaAreaRule $r) => $this->matches($r, $unit));
                    [$suite, $suiteTitle, $feature, $featureTitle] = $rule
                        ? [$rule->suite_key, $rule->suite_title, ...$this->feature($rule, $unit)]
                        : [self::UNSORTED, 'Not yet sorted', 'feature:unsorted.'.$unit->source, 'Not yet sorted: '.$unit->source];
                    $rule ? $mapped++ : $unsorted++;
                    $this->node($suite, QaUnit::LEVEL_SUITE, null, $suiteTitle, $suite, null);
                    $this->node($feature, QaUnit::LEVEL_FEATURE, $suite, $featureTitle, $suite, $feature);
                    QaUnit::query()->where('key', $unit->key)->orWhere('parent_key', $unit->key)
                        ->update(['suite_key' => $suite, 'feature_key' => $feature]);
                    if ($unit->parent_key !== $feature) {
                        QaUnit::query()->where('key', $unit->key)->update(['parent_key' => $feature]);
                    }
                }
            });

            // A feature or suite no live unit sits under any more (its rule changed, its units retired) retires too.
            $usedFeatures = QaUnit::query()->live()->where('level', QaUnit::LEVEL_UNIT)->distinct()->pluck('feature_key')->filter()->all();
            QaUnit::query()->live()->where('level', QaUnit::LEVEL_FEATURE)->whereNotIn('key', $usedFeatures)->update(['retired_at' => now()]);
            $usedSuites = QaUnit::query()->live()->where('level', QaUnit::LEVEL_FEATURE)->distinct()->pluck('suite_key')->filter()->all();
            QaUnit::query()->live()->where('level', QaUnit::LEVEL_SUITE)->whereNotIn('key', $usedSuites)->update(['retired_at' => now()]);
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

        return match ($rule->match_type) {
            QaAreaRule::MATCH_ROUTE_PREFIX => isset($detail['uri']) && str_starts_with((string) $detail['uri'], $rule->pattern),
            QaAreaRule::MATCH_PAGE_PREFIX => isset($detail['route']) && str_starts_with((string) $detail['route'], $rule->pattern),
            QaAreaRule::MATCH_SOURCE => $unit->source === $rule->pattern,
            default => false,
        };
    }

    private function node(string $key, string $level, ?string $parent, string $title, string $suite, ?string $feature): void
    {
        $row = QaUnit::query()->where('key', $key)->first();
        $attrs = ['level' => $level, 'parent_key' => $parent, 'kind' => $level, 'source' => 'areas', 'title' => $title,
            'fingerprint' => hash('sha256', $title), 'suite_key' => $suite, 'feature_key' => $feature, 'retired_at' => null];
        $row ? $row->fill($attrs)->save() : QaUnit::create($attrs + ['key' => $key]);
    }
}
