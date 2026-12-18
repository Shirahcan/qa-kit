<?php

namespace Shirahcan\QaKit\Walk\Bootstrap;

/**
 * How a walk reaches ONE kind of thing a product (or a shared service) keeps, and in which states (v0.72.0, plan
 * walk-bootstrap-2026-12-18). The product declares one per entity; together they must cover every model it has, so a
 * new model cannot ship with no way for a walk to reach it ({@see EntityCatalogue::undeclared()}).
 *
 * - tier: `state` (made and moved through real flows), `reference` (shared catalogue; a walk may only overlay its own
 *   variant), `derived` (logs, events, snapshots: appear because a flow ran, read with fetch), `tooling` (the test
 *   tooling's own).
 * - maker: the resource key that makes it (`case`, `document_request`), `via:<resource>` when its root's flow makes
 *   it, or null for a tier that is never made.
 * - states: state => meaning; a state not built yet is listed in `planned` with the plan phase that builds it, so the
 *   gap is visible, never silent.
 */
final class EntityDeclaration
{
    public const TIERS = ['state', 'reference', 'derived', 'tooling'];

    /**
     * @param  list<string>  $models  class basenames (or a service's own entity names) this entry covers
     * @param  array<string, string>  $states
     * @param  array<string, string>  $planned  state => plan phase that will build it
     */
    public function __construct(
        public readonly string $key,
        public readonly string $tier,
        public readonly array $models,
        public readonly ?string $maker = null,
        public readonly array $states = [],
        public readonly array $planned = [],
        public readonly string $service = 'host',
        public readonly string $note = '',
    ) {
        if (! in_array($tier, self::TIERS, true)) {
            throw new \InvalidArgumentException("\"{$tier}\" is not a tier: use one of ".implode(', ', self::TIERS).'.');
        }
        if ($tier === 'state' && $maker === null) {
            throw new \InvalidArgumentException("{$key} is a state entity, so it needs a maker (a resource key, or via:<resource>).");
        }
    }

    /** A walk can reach it now: never-made tiers always, a state entity once it has at least one built state. */
    public function built(): bool
    {
        return $this->tier !== 'state' || $this->states !== [];
    }
}
