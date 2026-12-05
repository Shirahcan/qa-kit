<?php

namespace Shirahcan\QaKit\Resources;

/** One chunk of a resource: where it sits (k of N, lines) and its numbered text. */
final class Chunk
{
    /** @param list<string> $sections */
    public function __construct(
        public readonly string $handle,
        public readonly int $k,
        public readonly int $of,
        public readonly int $fromLine,
        public readonly int $toLine,
        public readonly array $sections,
        public readonly string $text,
        public readonly int $tokens,
    ) {}

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return ['handle' => $this->handle, 'chunk' => $this->k, 'of' => $this->of, 'lines' => "{$this->fromLine}-{$this->toLine}",
            'sections' => $this->sections, 'text' => $this->text];
    }
}
