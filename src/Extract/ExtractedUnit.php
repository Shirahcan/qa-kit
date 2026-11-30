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
        /** What it is, who uses it and what "working" means, in a non-technical reader's words (v0.7.0). */
        public readonly ?string $description = null,
        /** @var list<string> who it is for (QaUnit::AUDIENCES); empty inherits the feature's */
        public readonly array $audiences = [],
        /** @var ?array<string, mixed> a behaviour check's spec: start, where, do, expect, variant (v0.8.0) */
        public readonly ?array $spec = null,
        /** @var list<string> the checks this one builds on (their keys) */
        public readonly array $buildsOn = [],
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

    /** The same unit, described. Wording only: it never changes the fingerprint. */
    public function described(?string $description, array $audiences = []): self
    {
        return new self($this->key, $this->level, $this->kind, $this->title, $this->parentKey, $this->detail, $this->excludedReason,
            $description !== null && trim($description) !== '' ? trim($description) : null, array_values(array_unique($audiences)),
            $this->spec, $this->buildsOn);
    }

    /**
     * A behaviour check: what it starts from, where it happens, what is done and what to expect, and the checks it
     * builds on. Unlike wording, the spec IS what is tested, so changing it changes the fingerprint (old passes go stale).
     *
     * @param  array<string, mixed>  $spec
     * @param  list<string>  $buildsOn
     */
    public function specified(array $spec, array $buildsOn = []): self
    {
        return new self($this->key, $this->level, $this->kind, $this->title, $this->parentKey, $this->detail, $this->excludedReason,
            $this->description, $this->audiences, $spec, array_values(array_unique($buildsOn)));
    }

    /**
     * What the code says about the unit, never its wording: renaming a page or rewording a check in plain words must not
     * throw away the passes it already has (v0.6.2).
     */
    public function fingerprint(): string
    {
        $facts = $this->kind."\n".json_encode($this->detail, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        if ($this->spec !== null) {
            $facts .= "\n".json_encode([$this->spec, $this->buildsOn], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        }

        return hash('sha256', $facts);
    }

    /** The v0.6.1-and-earlier fingerprint (title + detail): a row still carrying it is unchanged when only its title moved. */
    public function legacyFingerprint(?string $title = null): string
    {
        return hash('sha256', ($title ?? $this->title)."\n".json_encode($this->detail, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
    }
}
