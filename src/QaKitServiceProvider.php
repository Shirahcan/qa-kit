<?php

namespace Shirahcan\QaKit;

use Illuminate\Support\ServiceProvider;

/**
 * The shared test register (spec: Portify docs/superpowers/specs/2026-11-29-porter-test-register-design.md).
 *
 * The kit holds the register's tables and models, the extractor contract and the generic Laravel extractors, and the
 * coverage and evidence logic. A product supplies its own extractors by tagging them `qa-kit.extractors`, and its own
 * settings (claim expiry, commit) through the providers bound in its service provider. The kit never reads a
 * product's config directly.
 */
class QaKitServiceProvider extends ServiceProvider
{
    public const EXTRACTORS_TAG = 'qa-kit.extractors';

    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/qa-kit.php', 'qa-kit');
    }

    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/../database/migrations');
        $this->publishes([__DIR__.'/../config/qa-kit.php' => config_path('qa-kit.php')], 'qa-kit-config');
    }
}
