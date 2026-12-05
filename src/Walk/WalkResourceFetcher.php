<?php

namespace Shirahcan\QaKit\Walk;

/**
 * Reads test data for `server fetch <key> ...`. Read-only, and only rows the run's tester may treat as test data.
 * Nothing matched is a {@see WalkResourceResult} with a null value and the reason, never an exception.
 */
interface WalkResourceFetcher extends WalkResource
{
    /**
     * @param  array<string, mixed>  $options
     */
    public function fetch(WalkResourceRun $run, array $options): WalkResourceResult;
}
