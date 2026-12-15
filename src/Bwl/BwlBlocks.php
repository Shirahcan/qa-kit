<?php

namespace Shirahcan\QaKit\Bwl;

/**
 * Where a conditional's branches end (v0.60.0, owner 2026-12-15). `if ... [else ...] end if`: the engine records the
 * `if` with whether its check held, and {@see \Shirahcan\QaKit\Models\QaWalk::record()} moves the cursor with these, so
 * every engine (the tab, the demo player, the api engine) takes the same branch the same way.
 *
 * Steps are {@see BwlStep::toArray()} arrays. Nested ifs are passed over; loops are already written out by the time
 * an `if` inside one runs ({@see BwlLoop}).
 */
final class BwlBlocks
{
    /**
     * Where to go when the `if` at $ifIdx did not hold: the step after its `else`, or after its `end if`.
     *
     * @param  list<array<string, mixed>>  $steps
     */
    public static function whenFalse(array $steps, int $ifIdx): int
    {
        [$else, $end] = self::branches($steps, $ifIdx);

        return ($else ?? $end) + 1;
    }

    /**
     * Where to go when the `else` at $elseIdx is reached (its `if` held, so its own steps are passed over): the step
     * after the `end if`.
     *
     * @param  list<array<string, mixed>>  $steps
     */
    public static function afterElse(array $steps, int $elseIdx): int
    {
        return self::closing($steps, $elseIdx) + 1;
    }

    /**
     * The `else` (or null) and the `end if` of the `if` at $ifIdx.
     *
     * @param  list<array<string, mixed>>  $steps
     * @return array{0: ?int, 1: int}
     */
    public static function branches(array $steps, int $ifIdx): array
    {
        $depth = 0;
        $else = null;
        for ($i = $ifIdx + 1, $n = count($steps); $i < $n; $i++) {
            $verb = $steps[$i]['verb'] ?? '';
            if ($verb === 'if') {
                $depth++;
            } elseif ($verb === 'else' && $depth === 0) {
                $else ??= $i;
            } elseif (self::endsIf($steps[$i])) {
                if ($depth === 0) {
                    return [$else, $i];
                }
                $depth--;
            }
        }
        throw new \DomainException('This if is never closed: add end if after its last step.');
    }

    /** The `end if` closing the block the step at $from sits in. */
    private static function closing(array $steps, int $from): int
    {
        $depth = 0;
        for ($i = $from + 1, $n = count($steps); $i < $n; $i++) {
            $verb = $steps[$i]['verb'] ?? '';
            if ($verb === 'if') {
                $depth++;
            } elseif (self::endsIf($steps[$i])) {
                if ($depth === 0) {
                    return $i;
                }
                $depth--;
            }
        }
        throw new \DomainException('This else has no end if after it.');
    }

    /** @param array<string, mixed> $step */
    private static function endsIf(array $step): bool
    {
        return ($step['verb'] ?? '') === 'end' && (($step['args']['what'] ?? '') === 'if');
    }
}
