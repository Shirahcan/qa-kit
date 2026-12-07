<?php

namespace Shirahcan\QaKit\Tests;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Shirahcan\QaKit\Bwl\Bwl;

/**
 * The server's half of the fill contract (resources/bwl/fill-cases.json). ai-ui's walkFill runs the same file in
 * Portify (bwlFillConformance), so the tab and the server fill a walk's {name} the same way (audit 2026-12-06, finding 7).
 */
class BwlFillCasesTest extends TestCase
{
    /** @return array<string, array{0: string, 1: array<string, string>, 2: string, 3: array<string, mixed>}> */
    public static function cases(): array
    {
        $file = json_decode((string) file_get_contents(__DIR__.'/../resources/bwl/fill-cases.json'), true, flags: JSON_THROW_ON_ERROR);
        $out = [];
        foreach ($file['cases'] as $c) {
            $out[$c['why']] = [$c['value'], $c['saved'], $c['filled'], $c['exprs'] ?? []];
        }

        return $out;
    }

    /**
     * @param  array<string, string>  $saved
     * @param  array<string, mixed>  $exprs  what the tab is handed for each expression (v0.47.0)
     */
    #[DataProvider('cases')]
    public function test_fill_matches_the_shared_case(string $value, array $saved, string $filled, array $exprs): void
    {
        $this->assertSame($filled, Bwl::fill($value, $saved));
        // The tab cannot parse PSL: each stored program must be exactly what the parser compiles for that value.
        $compiled = [];
        foreach (Bwl::expressions($value) as [, $inner]) {
            $compiled[$inner] = \Shirahcan\Pml\Psl\Expression::compile($inner);
        }
        $this->assertSame($compiled, $exprs);
    }
}
