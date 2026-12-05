<?php

namespace Shirahcan\QaKit\Walk;

/** The walk run a make or fetch happens in: who is testing, which run, and what it has saved so far. */
final class WalkResourceRun
{
    /**
     * @param  array<string, string>  $saved
     */
    public function __construct(
        public readonly string $runId,
        public readonly string $testerId,
        public readonly array $saved = [],
    ) {}
}
