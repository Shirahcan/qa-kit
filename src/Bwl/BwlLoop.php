<?php

namespace Shirahcan\QaKit\Bwl;

/**
 * Writes a loop out at the cursor (v0.35.0, owner 2026-12-05). When a walk reaches `for each <item> in {<list>}`, the
 * engine that holds the steps calls {@see self::expand()}: the steps up to the matching `end each` are repeated once per
 * item, `{item}` and `{item.field}` rewritten to `{list.<i>}` / `{list.<i>.field}`, and the `end each` is dropped. So
 * every engine downstream (the tab, the demo player, the api engine) only ever sees ordinary steps.
 *
 * The list is read from the walk's saved names, where a fetched list is saved flat ({@see \Shirahcan\QaKit\Walk\WalkResourceResult::saved()}):
 * `<list>.count`, `<list>.0.id`, ...
 */
final class BwlLoop
{
    /** A walk is not a batch job. */
    public const MAX_ITEMS = 50;

    /**
     * @param  list<array<string, mixed>>  $steps  steps as {@see BwlStep::toArray()}
     * @param  array<string, string>  $saved
     * @return array{steps: list<array<string, mixed>>, items: int, note: string}
     *
     * @throws \DomainException with the reason, in words a person reads, when the loop cannot run
     */
    public static function expand(array $steps, int $cursor, array $saved): array
    {
        $for = $steps[$cursor] ?? null;
        if (($for['verb'] ?? null) !== 'for') {
            throw new \DomainException('There is no loop at this step.');
        }
        $item = (string) $for['args']['item'];
        $end = self::matchingEnd($steps, $cursor);
        if (isset($for['args']['values'])) {
            return self::expandWritten($steps, $cursor, $end, $for, $item, array_values((array) $for['args']['values']));
        }
        $list = (string) $for['args']['list'];
        if (! isset($saved[$list.'.count'])) {
            throw new \DomainException("{{$list}} is not a list: fetch it with a named fetch whose spec picks all (server fetch <name> ... as={$list}).");
        }
        $count = (int) $saved[$list.'.count'];
        if ($count > self::MAX_ITEMS) {
            throw new \DomainException("{{$list}} holds {$count} items; a loop runs at most ".self::MAX_ITEMS.'. Narrow the fetch (where=..., limit=...).');
        }
        if ($count === 0 && (int) ($for['args']['min'] ?? 0) > 0) {
            throw new \DomainException("{{$list}} is empty, and the loop needs at least 1 item.");
        }
        $body = array_slice($steps, $cursor + 1, $end - $cursor - 1);
        $out = [];
        for ($i = 0; $i < $count; $i++) {
            foreach ($body as $step) {
                $copy = self::rewrite($step, $item, $list.'.'.$i);
                $copy['loop'] = [...(array) ($step['loop'] ?? []), ['list' => $list, 'index' => $i, 'of' => $count]];
                $out[] = $copy;
            }
        }
        $note = $count === 0 ? "No items in {{$list}}: the loop ran 0 times." : "Wrote out the loop over {{$list}}: {$count} item(s).";
        $for['args']['expanded'] = $count;

        return [
            'steps' => [...array_slice($steps, 0, $cursor), $for, ...$out, ...array_slice($steps, $end + 1)],
            'items' => $count,
            'note' => $note,
        ];
    }

    /**
     * A written list (v0.51.0): `for each role in [client, consultant]`. Each copy reads `{role}` as the value itself,
     * so nothing has to be saved.
     *
     * @param  list<array<string, mixed>>  $steps
     * @param  array<string, mixed>  $for
     * @param  list<string>  $values
     * @return array{steps: list<array<string, mixed>>, items: int, note: string}
     */
    private static function expandWritten(array $steps, int $cursor, int $end, array $for, string $item, array $values): array
    {
        $count = count($values);
        $body = array_slice($steps, $cursor + 1, $end - $cursor - 1);
        $pattern = '/(?<!\\\\)\{'.preg_quote($item, '/').'\}/';
        $out = [];
        foreach ($values as $i => $value) {
            foreach ($body as $step) {
                array_walk_recursive($step, function (&$v) use ($pattern, $value) {
                    if (is_string($v)) {
                        $v = (string) preg_replace_callback($pattern, fn () => $value, $v);
                    }
                });
                $step['loop'] = [...(array) ($step['loop'] ?? []), ['list' => '['.implode(', ', $values).']', 'index' => $i, 'of' => $count]];
                $out[] = $step;
            }
        }
        $for['args']['expanded'] = $count;

        return [
            'steps' => [...array_slice($steps, 0, $cursor), $for, ...$out, ...array_slice($steps, $end + 1)],
            'items' => $count,
            'note' => "Wrote out the loop over [".implode(', ', $values)."]: {$count} item(s).",
        ];
    }

    /** The index of the `end each` that closes the loop opened at `$cursor`. */
    public static function matchingEnd(array $steps, int $cursor): int
    {
        $depth = 0;
        for ($i = $cursor + 1, $n = count($steps); $i < $n; $i++) {
            $verb = $steps[$i]['verb'] ?? '';
            if ($verb === 'for') {
                $depth++;
            } elseif ($verb === 'end' && ($steps[$i]['args']['what'] ?? '') === 'each') {
                if ($depth === 0) {
                    return $i;
                }
                $depth--;
            }
        }
        throw new \DomainException('This loop is never closed: add end each after its last step.');
    }

    /**
     * Every string in the step (its args and its raw line): `{item}` -> `{prefix}`, `{item.x}` -> `{prefix.x}`.
     *
     * @param  array<string, mixed>  $step
     * @return array<string, mixed>
     */
    private static function rewrite(array $step, string $item, string $prefix): array
    {
        $pattern = '/(?<!\\\\)\{'.preg_quote($item, '/').'(?=[.}])/';
        array_walk_recursive($step, function (&$v) use ($pattern, $prefix) {
            if (is_string($v)) {
                $v = (string) preg_replace($pattern, '{'.$prefix, $v);
            }
        });

        return $step;
    }
}
