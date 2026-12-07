<?php

namespace Shirahcan\QaKit\Tests;

use PHPUnit\Framework\TestCase;
use Shirahcan\QaKit\Models\QaWalk;

/** A walk's {name} values are its plain saved values; structured bookkeeping (a guided run's guide) is never one. */
class WalkFillValuesTest extends TestCase
{
    public function test_only_plain_values_fill_and_every_one_is_a_string(): void
    {
        $walk = (new QaWalk)->forceFill(['saved' => [
            'case' => 42, 'who' => 'maria@example.com', 'paid' => true, 'none' => null,
            QaWalk::GUIDE => ['title' => 'Upload a passport', 'items' => [['person' => null]]],
        ]]);

        $this->assertSame(['case' => '42', 'who' => 'maria@example.com', 'paid' => '1', 'none' => ''], $walk->fillValues());
    }
}
