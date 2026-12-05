<?php

namespace Shirahcan\QaKit\Walk;

/**
 * Makes test data for `server make <key> ...`. The product tags what it makes with the run (its clean-up ledger)
 * before returning; the kit never writes a product's tables.
 */
interface WalkResourceMaker extends WalkResource
{
    /**
     * @param  array<string, mixed>  $options  the step's options, dotted keys already expanded, meta keys (as, if_unset) removed
     */
    public function make(WalkResourceRun $run, array $options): WalkResourceResult;
}
