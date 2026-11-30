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
        return ['ok' => $this->ok(), 'steps' => array_map(fn (BwlStep $s) => $s->toArray(), $this->steps),
            'problems' => array_map(fn (BwlProblem $p) => $p->toArray(), $this->problems)];
    }
}
