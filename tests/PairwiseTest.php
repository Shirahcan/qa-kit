<?php

namespace Shirahcan\QaKit\Tests;

use PHPUnit\Framework\TestCase;
use Shirahcan\QaKit\Setups\Pairwise;

class PairwiseTest extends TestCase
{
    /** @param  list<array<string, string>>  $rows */
    private function covered(array $rows, string $a, string $va, string $b, string $vb): bool
    {
        foreach ($rows as $r) {
            if ($r[$a] === $va && $r[$b] === $vb) {
                return true;
            }
        }

        return false;
    }

    public function test_every_pair_is_covered_in_far_fewer_setups_than_the_full_product(): void
    {
        $dims = [
            'family' => ['alone', 'spouse', 'children'],
            'payer' => ['client', 'guardian', 'instalments'],
            'consultant' => ['marketplace', 'byo', 'co-counsel'],
        ];
        $rows = (new Pairwise)->build($dims);

        $this->assertLessThanOrEqual(12, count($rows));
        foreach (['family', 'payer', 'consultant'] as $i => $a) {
            foreach (array_slice(['family', 'payer', 'consultant'], $i + 1) as $b) {
                foreach ($dims[$a] as $va) {
                    foreach ($dims[$b] as $vb) {
                        $this->assertTrue($this->covered($rows, $a, $va, $b, $vb), "{$a}={$va} with {$b}={$vb}");
                    }
                }
            }
        }
    }

    public function test_a_combination_that_cannot_exist_is_never_built_and_is_named(): void
    {
        $p = new Pairwise;
        $rows = $p->build(
            ['principal' => ['adult', 'minor'], 'signs' => ['self', 'guardian'], 'pays' => ['self', 'guardian']],
            fn (array $c) => ! (($c['principal'] ?? null) === 'minor' && ($c['signs'] ?? null) === 'self'),
        );

        foreach ($rows as $r) {
            $this->assertFalse($r['principal'] === 'minor' && $r['signs'] === 'self');
        }
        $this->assertTrue($this->covered($rows, 'principal', 'minor', 'pays', 'self'));
        $this->assertContains(['principal', 'minor', 'signs', 'self'], $p->uncovered());
    }
}
