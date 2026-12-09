<?php

namespace Shirahcan\QaKit\Events;

/**
 * The register marked these units' passes stale: their code changed since they last passed (v0.55.2). Fired once per
 * register write, after it commits. A product listens to close what was built on those passes (Portify: tester-facing
 * flows close again and their testers are told).
 */
final class CoverageWentStale
{
    /** @param  list<string>  $unitKeys */
    public function __construct(public readonly array $unitKeys) {}
}
