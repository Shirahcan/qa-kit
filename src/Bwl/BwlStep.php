<?php

namespace Shirahcan\QaKit\Bwl;

/**
 * One step of a walk. `args` by verb: target = [role, name]; value, path, person, key, document, name as strings;
 * server: op + params; expect: what + its own fields (words, target, value, method, path, status, model, where, count,
 * params).
 */
final class BwlStep
{
    /** @param  array<string, mixed>  $args */
    public function __construct(
        public readonly int $line,
        public readonly string $verb,
        public readonly array $args,
        public readonly string $raw,
    ) {}

    /** Where it runs: tab, server or both (an expectation reads its own engine). */
    public function engine(): string
    {
        // v0.60.0: an `if` runs where its check runs (a page check in the tab, a fetch or an email on the server).
        if ($this->verb === 'expect' || $this->verb === 'if') {
            return (string) (Bwl::expectations()[$this->args['what'] ?? '']['engine'] ?? 'both');
        }
        // v0.51.0: a money figure is read off the page.
        if ($this->verb === 'save' && isset($this->args['amount'])) {
            return 'tab';
        }
        // v0.66.0: `end while` waits in the tab for the op its while started (the narration, the ring).
        if ($this->verb === 'end' && ($this->args['what'] ?? null) === 'while') {
            return 'tab';
        }

        return (string) (Bwl::verbs()[$this->verb]['engine'] ?? 'both');
    }

    /** @return array{line: int, verb: string, args: array<string, mixed>, engine: string, raw: string} */
    public function toArray(): array
    {
        return ['line' => $this->line, 'verb' => $this->verb, 'args' => $this->args, 'engine' => $this->engine(), 'raw' => $this->raw];
    }
}
