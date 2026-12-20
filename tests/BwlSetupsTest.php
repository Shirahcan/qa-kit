<?php

namespace Shirahcan\QaKit\Tests;

use PHPUnit\Framework\TestCase;
use Shirahcan\QaKit\Bwl\BwlParser;
use Shirahcan\QaKit\Bwl\BwlSetups;

/** Presets (v0.73.0): `server setup <area/name>` expands in place, so every reader sees the same steps. */
class BwlSetupsTest extends TestCase
{
    /** @var array<string, string> */
    private array $presets = [];

    protected function setUp(): void
    {
        $this->presets = [
            'cases/paid' => "# setup: A paid case\n# param: client=client\n# param: package=\"visitor visa\"\n# param: first\n"
                ."server make user first_name=\"<<first>>\" last_name=\"Setup\" as=<<client>>\n"
                ."server make case client={<<client>>} package=\"<<package>>\" as=case\nserver pay case={case}",
            'cases/nested' => "server setup cases/paid first=Nia\nserver make advance_test_case case={case} to=\"checklist\"",
            'loops/self' => 'server setup loops/self',
            'cases/undeclared' => 'server make user first_name="<<nobody>>" as=x',
        ];
        BwlSetups::from(fn (string $name) => $this->presets[$name] ?? null);
    }

    protected function tearDown(): void
    {
        BwlSetups::from(null);
    }

    public function test_a_preset_expands_in_place_with_its_parameters_and_each_step_keeps_the_setup_line(): void
    {
        $script = (new BwlParser)->parse("# a walk\nserver setup cases/paid first=Pia client=pia\nas {pia}");

        $this->assertSame([], $script->problems);
        $this->assertCount(4, $script->steps);
        $this->assertSame('Pia', $script->steps[0]->args['params']['first_name']);
        $this->assertSame('pia', $script->steps[0]->args['params']['as']);
        $this->assertSame('{pia}', $script->steps[1]->args['params']['client']);
        $this->assertSame('visitor visa', $script->steps[1]->args['params']['package'], 'a default with spaces');
        $this->assertSame([2, 2, 2, 3], array_map(fn ($s) => $s->line, $script->steps));
    }

    public function test_a_preset_may_use_another(): void
    {
        $script = (new BwlParser)->parse('server setup cases/nested');

        $this->assertSame([], $script->problems);
        $this->assertCount(4, $script->steps);
        $this->assertSame('Nia', $script->steps[0]->args['params']['first_name']);
    }

    public function test_refusals_are_located_and_in_words(): void
    {
        $problems = fn (string $walk) => array_map(fn ($p) => $p->message, (new BwlParser)->parse($walk)->problems);

        $this->assertStringContainsString('needs first=', $problems('server setup cases/paid')[0]);
        $this->assertStringContainsString('has no parameter colour', $problems('server setup cases/paid first=A colour=red')[0]);
        $this->assertStringContainsString('There is no preset cases/missing', $problems('server setup cases/missing')[0]);
        $this->assertStringContainsString('sets itself up', $problems('server setup loops/self')[0]);
        $this->assertStringContainsString('declares no "# param: nobody"', $problems('server setup cases/undeclared')[0]);
        $this->assertStringContainsString('There is no preset ../etc', $problems('server setup ../etc')[0], 'a path is never a name');

        BwlSetups::from(null);
        $this->assertStringContainsString('There is no preset', $problems('server setup cases/paid first=A')[0], 'a product with no presets');
    }

    public function test_a_preset_says_what_it_sets_up_and_what_it_takes(): void
    {
        $text = $this->presets['cases/paid'];
        $this->assertSame('A paid case', BwlSetups::title($text));
        $this->assertSame(['client' => 'client', 'package' => 'visitor visa', 'first' => null], BwlSetups::params($text));
    }
}
