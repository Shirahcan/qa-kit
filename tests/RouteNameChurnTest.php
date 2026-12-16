<?php

namespace Shirahcan\QaKit\Tests;

use Shirahcan\QaKit\Extract\ExtractedUnit;
use Shirahcan\QaKit\Extract\RouteExtractor;
use Shirahcan\QaKit\Extract\UnitExtractor;
use Shirahcan\QaKit\Extract\UnitTreeWriter;
use Shirahcan\QaKit\Models\QaCoverage;

/**
 * Portify 2026-12-16 (a tester's notes progress fell from 100% to 70% with nothing changed): an unnamed route gets a
 * RANDOM `generated::` name on every route cache, and that name was in the fingerprint, so each deploy staled the passes.
 */
class RouteNameChurnTest extends RegisterTestCase
{
    /** @param  list<ExtractedUnit>  $units */
    private function routes(array $units): UnitExtractor
    {
        return new class($units) implements UnitExtractor
        {
            public function __construct(private array $units) {}

            public function source(): string
            {
                return 'routes';
            }

            public function extract(): iterable
            {
                return $this->units;
            }
        };
    }

    private function route(?string $name, string $group = 'shared'): array
    {
        return [
            ExtractedUnit::unit('route:POST api/v1/cases/{id}/notes', 'route', 'Add a note',
                ['method' => 'POST', 'uri' => 'api/v1/cases/{id}/notes', 'name' => $name, 'group' => $group]),
            ExtractedUnit::atomic('route:POST api/v1/cases/{id}/notes', 'refuse:403', 'refusal', 'Refuses someone not allowed (403)'),
        ];
    }

    public function test_a_made_up_route_name_is_not_kept(): void
    {
        $this->assertNull(RouteExtractor::givenName('generated::P0DepeHGRrswpYUN'));
        $this->assertNull(RouteExtractor::givenName(null));
        $this->assertSame('cases.notes.store', RouteExtractor::givenName('cases.notes.store'));
    }

    public function test_a_new_made_up_name_keeps_the_passes_and_a_real_change_does_not(): void
    {
        $writer = new UnitTreeWriter;
        // As written before the fix: the random name stored.
        $writer->write($this->routes($this->route('generated::AAAA')));
        QaCoverage::query()->create(['unit_key' => 'route:POST api/v1/cases/{id}/notes#refuse:403', 'phase' => 'dev', 'stale' => false]);

        // The next deploy: another random name, now dropped. Nothing changed, so the pass stands.
        $writer->write($this->routes($this->route(RouteExtractor::givenName('generated::BBBB'))));
        $this->assertFalse((bool) QaCoverage::query()->where('unit_key', 'route:POST api/v1/cases/{id}/notes#refuse:403')->value('stale'));

        // A real change (the route moved to the admin group) still asks for a fresh pass.
        $writer->write($this->routes($this->route(null, 'admin')));
        $this->assertTrue((bool) QaCoverage::query()->where('unit_key', 'route:POST api/v1/cases/{id}/notes#refuse:403')->value('stale'));
    }
}
