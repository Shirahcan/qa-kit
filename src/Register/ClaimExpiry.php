<?php

namespace Shirahcan\QaKit\Register;

/**
 * How long a claim lasts, from the product's own setting. The kit never reads a product's config; the product binds
 * this. It must THROW when the setting is unset: a claim that silently never expires (or expires at once) is worse
 * than a refused claim somebody reports.
 */
interface ClaimExpiry
{
    public function days(): int;
}
