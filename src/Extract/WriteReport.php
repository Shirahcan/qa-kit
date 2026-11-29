<?php

namespace Shirahcan\QaKit\Extract;

/** What one extraction changed, per source. */
final class WriteReport
{
    /** @var array<string, array{added: int, changed: int, retired: int, unchanged: int, restored: int}> */
    public array $sources = [];

    public function count(string $source, string $what): void
    {
        $this->sources[$source] ??= ['added' => 0, 'changed' => 0, 'retired' => 0, 'unchanged' => 0, 'restored' => 0];
        $this->sources[$source][$what]++;
    }

    public function total(string $what): int
    {
        return array_sum(array_column($this->sources, $what));
    }
}
