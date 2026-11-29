<?php

namespace Shirahcan\QaKit\Extract;

use Shirahcan\QaKit\Models\QaUnit;

/** One unit (or atomic unit) an extractor read from code. Its key is stable across runs, so the register can diff it. */
final class ExtractedUnit
{
    /** @param  array<string, mixed>  $detail */
    public function __construct(
        public readonly string $key,
        public readonly string $level,
        public readonly string $kind,
        public readonly string $title,
        public readonly ?string $parentKey = null,
        public readonly array $detail = [],
        public readonly ?string $excludedReason = null,
    ) {
        if (! in_array($level, [QaUnit::LEVEL_UNIT, QaUnit::LEVEL_ATOMIC], true)) {
            throw new \InvalidArgumentException("An extractor yields units and atomic units, not {$level} ({$key}); suites and features come from the area rules.");
        }
        if ($level === QaUnit::LEVEL_ATOMIC && $parentKey === null) {
            throw new \InvalidArgumentException("The atomic unit {$key} needs its unit as parent.");
        }
    }

    public static function unit(string $key, string $kind, string $title, array $detail = [], ?string $excludedReason = null): self
    {
        return new self($key, QaUnit::LEVEL_UNIT, $kind, $title, null, $detail, $excludedReason);
    }

    /** An atomic unit of $parent: its key is the parent's key plus `#` plus $suffix. */
    public static function atomic(string $parent, string $suffix, string $kind, string $title, array $detail = []): self
    {
        return new self($parent.'#'.$suffix, QaUnit::LEVEL_ATOMIC, $kind, $title, $parent, $detail);
    }

    public function fingerprint(): string
    {
        return hash('sha256', $this->title."\n".json_encode($this->detail, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
    }
}
