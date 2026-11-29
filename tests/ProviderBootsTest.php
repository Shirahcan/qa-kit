<?php

namespace Shirahcan\QaKit\Tests;

use Orchestra\Testbench\TestCase;
use Shirahcan\QaKit\QaKitServiceProvider;

class ProviderBootsTest extends TestCase
{
    protected function getPackageProviders($app): array
    {
        return [QaKitServiceProvider::class];
    }

    public function test_the_kit_boots_and_merges_its_config(): void
    {
        $this->assertSame([], config('qa-kit.routes.groups'));
        $this->assertArrayHasKey('page_manifest_url', config('qa-kit'));
    }
}
