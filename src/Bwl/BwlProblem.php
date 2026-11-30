<?php

namespace Shirahcan\QaKit\Bwl;

/** One located problem in a walk: the line and what is wrong, in words a person can act on. */
final class BwlProblem
{
    public function __construct(
        public readonly int $line,
        public readonly string $message,
        /** error: the walk cannot run; note: it runs, with this said (a tab-only step on the api engine). */
        public readonly string $severity = 'error',
    ) {}

    /** @return array{line: int, message: string, severity: string} */
    public function toArray(): array
    {
        return ['line' => $this->line, 'message' => $this->message, 'severity' => $this->severity];
    }
}
