<?php

namespace Shirahcan\QaKit\Walk;

/**
 * Moves something the walk ALREADY has forward to a named stage (v0.72.0, owner 2026-12-18: "a better, more general
 * advance op ... that should apply to all applicable entities - anything with steps or stages; specific targets may
 * support more optional or additional props"):
 *
 *     server advance what=case on={case} to=ready_to_file flow=consultant
 *     server advance what=document_request on={req} to=rejected reason="Blurry"
 *
 * The product resolves the reference, refuses anything that is not the walk's own test data, and walks it forward from
 * where it is now through the real flow, as the real actor, step by step. A stage behind the current one, or one the
 * product cannot reach from there, is refused in words naming why, never forced. Its own extra options (a case's
 * `flow`, a request's `reason`) are listed in describe() like any option.
 *
 * states() (from {@see WalkResourceStates}) lists the stages IN ORDER, so "forward" means something.
 */
interface WalkResourceAdvancer extends WalkResourceStates
{
    /**
     * The extra options THIS resource's advance takes (a case's `flow`, a request's `reason`), in the same shape as
     * describe()'s options; `what`, `on` and `to` are everyone's and are not listed.
     *
     * @return array<string, array{type: string, required?: bool, says: string}>
     */
    public function advanceOptions(): array;

    /**
     * @param  string  $ref  the reference as filled ({req} already read), usually the record's id
     * @param  array<string, mixed>  $options  the line's options, `what`, `on`, `to` and meta words removed
     */
    public function advance(WalkResourceRun $run, string $ref, string $to, array $options): WalkResourceResult;
}
