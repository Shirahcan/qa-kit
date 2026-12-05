<?php

namespace Shirahcan\QaKit\Walk;

/**
 * A kind of test data a walk can make or fetch by name (v0.35.0, owner 2026-12-05): `server make case ...`,
 * `server fetch invoice ...`. The product registers its handlers on {@see WalkResourceRegistry}; the parser, the
 * analyzer, the audit gate and Porter's writer all read the same registry, so a new handler reaches all of them with
 * no other edit.
 *
 * describe() is what Porter's writer is taught, in full (purpose, when, when not), so the model picks the resource
 * (owner 2026-11-25: models route, not code):
 *
 * - `purpose`, `when`, `when_not`: one sentence each.
 * - `options`: name => {type: string|int|bool|list|json, required: bool, says: string}.
 * - `open`: true when the handler takes options beyond those listed (the generic `record` resource takes a model's
 *   own fields) and validates them itself.
 * - `owns`: model classes this resource is the proper maker of; the generic `record` maker refuses them.
 */
interface WalkResource
{
    public function key(): string;

    /**
     * @return array{purpose: string, when: string, when_not: string, options: array<string, array{type: string, required?: bool, says: string}>, open?: bool, owns?: list<string>}
     */
    public function describe(): array;
}
