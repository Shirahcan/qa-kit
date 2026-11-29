<?php

namespace Shirahcan\QaKit\Tests;

use Shirahcan\QaKit\Models\QaUnit;

class UnitTreeTest extends RegisterTestCase
{
    private function unit(string $key, string $level, ?string $parent, array $extra = []): QaUnit
    {
        return QaUnit::create($extra + [
            'key' => $key, 'parent_key' => $parent, 'level' => $level, 'kind' => 'route', 'source' => 'routes',
            'title' => $key, 'fingerprint' => sha1($key),
        ]);
    }

    public function test_atomics_are_found_at_every_level_of_the_tree(): void
    {
        $suite = $this->unit('suite:lmia', QaUnit::LEVEL_SUITE, null);
        $feature = $this->unit('feature:lmia.candidates', QaUnit::LEVEL_FEATURE, 'suite:lmia');
        $unit = $this->unit('route:POST api/v1/employer/x', QaUnit::LEVEL_UNIT, 'feature:lmia.candidates',
            ['suite_key' => 'suite:lmia', 'feature_key' => 'feature:lmia.candidates']);
        $tag = ['suite_key' => 'suite:lmia', 'feature_key' => 'feature:lmia.candidates'];
        $this->unit($unit->key.'#field:email', QaUnit::LEVEL_ATOMIC, $unit->key, $tag);
        $this->unit($unit->key.'#refuse:422', QaUnit::LEVEL_ATOMIC, $unit->key, $tag);
        $this->unit('route:POST api/v1/other#refuse:404', QaUnit::LEVEL_ATOMIC, 'route:POST api/v1/other', ['suite_key' => 'suite:other']);

        $this->assertSame(2, $unit->atomics()->count());
        $this->assertSame(2, $feature->atomics()->count());
        $this->assertSame(2, $suite->atomics()->count(), 'another suite\'s atomic is not counted');
        $this->assertSame(['feature:lmia.candidates'], $suite->children()->pluck('key')->all());
        $this->assertSame(5, QaUnit::query()->live()->count() - 1);
    }
}
