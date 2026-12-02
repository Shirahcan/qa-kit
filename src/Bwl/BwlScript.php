<?php

namespace Shirahcan\QaKit\Bwl;

/** A parsed walk: its steps and every problem found, in line order. */
final class BwlScript
{
    /**
     * @param  list<BwlStep>  $steps
     * @param  list<BwlProblem>  $problems
     */
    public function __construct(public readonly array $steps, public readonly array $problems) {}

    public function ok(): bool
    {
        foreach ($this->problems as $p) {
            if ($p->severity === 'error') {
                return false;
            }
        }

        return true;
    }

    /** @param  list<BwlProblem>  $more */
    public function with(array $more): self
    {
        $all = [...$this->problems, ...$more];
        usort($all, fn (BwlProblem $a, BwlProblem $b) => $a->line <=> $b->line);

        return new self($this->steps, $all);
    }

    /** @return array{ok: bool, steps: list<array<string, mixed>>, problems: list<array{line: int, message: string, severity: string}>} */
    public function toArray(): array
    {
        return ['ok' => $this->ok(), 'steps' => self::placeRequestChecks(array_map(fn (BwlStep $s) => $s->toArray(), $this->steps)),
            'problems' => array_map(fn (BwlProblem $p) => $p->toArray(), $this->problems)];
    }

    /**
     * `expect request` checks the request the walk made LAST. When that was a server `call` (no tab action since), only
     * the server saw it, so the server takes the check (v0.10.7, 2026-12-02: 60 lines in Portify's authored walks put
     * `expect request` straight after a `call` in a browser walk, and the tab, looking for a request the page never
     * sent, failed every one). After a click or a page visit the tab still takes it, from what the page sent.
     *
     * @param  list<array<string, mixed>>  $steps
     * @return list<array<string, mixed>>
     */
    private static function placeRequestChecks(array $steps): array
    {
        $lastBy = null;
        foreach ($steps as $i => $step) {
            if ($step['verb'] === 'call') {
                $lastBy = 'server';
            } elseif (($step['engine'] === 'tab' && ! in_array($step['verb'], ['expect', 'wait_for'], true)) || $step['verb'] === 'goto') {
                $lastBy = 'tab';
            } elseif ($step['verb'] === 'expect' && ($step['args']['what'] ?? null) === 'request' && $lastBy === 'server') {
                $steps[$i]['engine'] = 'server';
            }
        }

        return $steps;
    }
}
