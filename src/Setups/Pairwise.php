<?php

namespace Shirahcan\QaKit\Setups;

/**
 * A small set of test setups in which every PAIR of values (across any two dimensions) appears at least once
 * (roadmap Part B): most defects need only two things to line up, so this tests what the full product would, at a
 * fraction of the setups (3 dimensions of 3 values: 9 or 10 instead of 27). Greedy, deterministic.
 *
 * A constraint rejects combinations that cannot exist (a minor principal cannot sponsor); a pair that ONLY appears in
 * rejected combinations is simply left uncovered, and {@see self::uncovered()} names it.
 */
final class Pairwise
{
    /** @var list<array{0: string, 1: string, 2: string, 3: string}> */
    private array $uncovered = [];

    /**
     * @param  array<string, list<string>>  $dimensions  dimension => its values
     * @param  (callable(array<string, string>): bool)|null  $allowed  true when a (partial or full) combination can exist
     * @return list<array<string, string>>
     */
    public function build(array $dimensions, ?callable $allowed = null): array
    {
        $dimensions = array_filter($dimensions, fn ($v) => $v !== []);
        $names = array_keys($dimensions);
        $allowed ??= fn () => true;
        if (count($names) < 2) {
            $only = $names[0] ?? null;

            return $only === null ? [] : array_values(array_filter(array_map(fn ($v) => [$only => $v], $dimensions[$only]), $allowed));
        }

        // Every pair still to cover, as "dimA=valA|dimB=valB"; pairs no allowed combination can hold are dropped.
        $todo = [];
        foreach ($names as $i => $a) {
            foreach (array_slice($names, $i + 1) as $b) {
                foreach ($dimensions[$a] as $va) {
                    foreach ($dimensions[$b] as $vb) {
                        if ($allowed([$a => $va, $b => $vb])) {
                            $todo[self::pair($a, $va, $b, $vb)] = true;
                        } else {
                            $this->uncovered[] = [$a, $va, $b, $vb];
                        }
                    }
                }
            }
        }

        $rows = [];
        while ($todo !== []) {
            // Seed from the first uncovered pair, then fill each other dimension with the value covering most new pairs.
            [$a, $va, $b, $vb] = explode('|', str_replace('=', '|', (string) array_key_first($todo)));
            $row = [$a => $va, $b => $vb];
            foreach ($names as $n) {
                if (isset($row[$n])) {
                    continue;
                }
                $pick = null;
                $pickGain = -1;
                foreach ($dimensions[$n] as $v) {
                    $try = $row + [$n => $v];
                    if (! $allowed($try)) {
                        continue;
                    }
                    $gain = 0;
                    foreach ($row as $k => $kv) {
                        $gain += isset($todo[self::ordered($k, $kv, $n, $v, $names)]) ? 1 : 0;
                    }
                    if ($gain > $pickGain) {
                        [$pick, $pickGain] = [$v, $gain];
                    }
                }
                if ($pick === null) {
                    $row = null;
                    break;
                }
                $row[$n] = $pick;
            }
            if ($row === null || ! $allowed($row)) {
                // The seed pair cannot be completed into a full allowed setup.
                unset($todo[(string) array_key_first($todo)]);
                $this->uncovered[] = [$a, $va, $b, $vb];

                continue;
            }
            $ordered = [];
            foreach ($names as $n) {
                $ordered[$n] = $row[$n];
            }
            foreach ($names as $i => $x) {
                foreach (array_slice($names, $i + 1) as $y) {
                    unset($todo[self::pair($x, $ordered[$x], $y, $ordered[$y])]);
                }
            }
            $rows[] = $ordered;
        }

        return $rows;
    }

    /** @return list<array{0: string, 1: string, 2: string, 3: string}> pairs no allowed setup can hold */
    public function uncovered(): array
    {
        return $this->uncovered;
    }

    private static function pair(string $a, string $va, string $b, string $vb): string
    {
        return "{$a}={$va}|{$b}={$vb}";
    }

    /** @param  list<string>  $names */
    private static function ordered(string $a, string $va, string $b, string $vb, array $names): string
    {
        return array_search($a, $names, true) < array_search($b, $names, true) ? self::pair($a, $va, $b, $vb) : self::pair($b, $vb, $a, $va);
    }
}
