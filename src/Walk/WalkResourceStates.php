<?php

namespace Shirahcan\QaKit\Walk;

/**
 * A resource that can be MADE in a named state (v0.72.0, plan walk-bootstrap-2026-12-18: "the ability to drive /
 * bootstrap / initialise any model/entity to any start-up configuration desired by a walk"):
 * `server make document_request case={case} state=rejected as=req`.
 *
 * Each state is reached through the product's REAL flow, as the real actor, never by writing the state column; the
 * maker's evidence lists every step it ran so the judge can see how the state was reached.
 *
 * states() is what Porter's writer and the audit gate read: name => one line saying what a person would see, IN the
 * order the thing moves through them. The FIRST is the one a make with no `state=` lands in; `server advance ... to=`
 * ({@see WalkResourceAdvancer}) moves forward along the same list.
 *
 * Some things carry their OWN stages (a case's journey steps, a person's onboarding stops): describe() then says so in
 * `open_stages` (one sentence: what else `to=` / `state=` may name), the listed states are the ones every one has, and a
 * name not listed is checked by the product when the walk runs.
 */
interface WalkResourceStates extends WalkResource
{
    /** @return array<string, string> state => what it means, the first being the default */
    public function states(): array;
}
