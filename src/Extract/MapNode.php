<?php

namespace Shirahcan\QaKit\Extract;

use Shirahcan\QaKit\Models\QaUnit;

/**
 * One node of the product map (v0.7.0): an area (suite) or a feature, which may sit under another feature (a
 * sub-feature). Written by MapWriter from a product's seed; code units land under it through the area rules.
 */
final class MapNode
{
    /**
     * @param  list<string>  $audiences
     * @param  array<string, mixed>  $detail
     */
    public function __construct(
        public readonly string $key,
        public readonly string $level,
        public readonly string $title,
        public readonly ?string $parentKey,
        public readonly ?string $description,
        public readonly array $audiences = [],
        public readonly array $detail = [],
    ) {
        if (! in_array($level, [QaUnit::LEVEL_SUITE, QaUnit::LEVEL_FEATURE], true)) {
            throw new \InvalidArgumentException("A map node is an area or a feature, not {$level} ({$key}).");
        }
        if ($level === QaUnit::LEVEL_FEATURE && $parentKey === null) {
            throw new \InvalidArgumentException("The feature {$key} needs its area or feature as parent.");
        }
        if ($description === null || trim($description) === '') {
            throw new \InvalidArgumentException("The map node {$key} needs a description: a tester reads it to know what to test.");
        }
        $unknown = array_diff($audiences, QaUnit::AUDIENCES);
        if ($unknown !== []) {
            throw new \InvalidArgumentException("The map node {$key} names an unknown audience: ".implode(', ', $unknown).'.');
        }
    }
}
