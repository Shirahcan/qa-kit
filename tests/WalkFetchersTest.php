<?php

namespace Shirahcan\QaKit\Tests;

use Illuminate\Support\Facades\Schema;
use Shirahcan\QaKit\Models\QaWalkFetcher;
use Shirahcan\QaKit\Models\QaWalkScript;

/** A walk's named fetchers are its own and go with it (v0.36.0, Portify plan walk-named-fetchers 01). */
class WalkFetchersTest extends RegisterTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        // The kit's in-memory SQLite runs without foreign keys; MySQL in a product always has them.
        Schema::enableForeignKeyConstraints();
    }

    private function script(string $unit): QaWalkScript
    {
        return QaWalkScript::create(['unit_key' => $unit, 'fingerprint' => 'fp', 'script' => 'goto /x']);
    }

    private function fetcher(QaWalkScript $script, string $name = 'paid_payment'): QaWalkFetcher
    {
        return QaWalkFetcher::create([
            'script_id' => $script->id, 'name' => $name, 'kind' => QaWalkFetcher::KIND_FETCH,
            'purpose' => "This case's completed payment", 'spec' => ['model' => 'Payment', 'where' => 'status=paid'],
            'params' => ['case'],
        ]);
    }

    public function test_deleting_a_script_deletes_its_fetchers(): void
    {
        $script = $this->script('a');
        $this->fetcher($script);
        $this->assertSame(1, $script->fetchers()->count());

        $script->delete();

        $this->assertSame(0, QaWalkFetcher::query()->count());
    }

    public function test_a_name_is_private_to_its_script(): void
    {
        $mine = $this->script('a');
        $theirs = $this->script('b');
        $this->fetcher($mine);
        $this->fetcher($theirs);

        $this->assertSame($mine->id, QaWalkFetcher::named($mine, 'paid_payment')?->script_id);
        $this->assertNull(QaWalkFetcher::named($mine, 'other'));

        $this->expectException(\Illuminate\Database\QueryException::class);
        $this->fetcher($mine);
    }

    /** v0.40.0: an owner that is not a script (a product's demo) holds its own, apart from every script's. */
    public function test_an_owner_key_holds_its_own_fetchers_apart_from_scripts(): void
    {
        $script = $this->script('a');
        $this->fetcher($script);
        $own = fn (string $owner) => QaWalkFetcher::create(['owner_key' => $owner, 'name' => 'paid_payment', 'kind' => QaWalkFetcher::KIND_FETCH,
            'purpose' => 'p', 'spec' => ['model' => 'Payment'], 'params' => []]);
        $mine = $own('demo:1');
        $own('demo:2');

        $this->assertSame($mine->id, QaWalkFetcher::ownedBy('demo:1', 'paid_payment')?->id);
        $this->assertNull(QaWalkFetcher::ownedBy('demo:3', 'paid_payment'));
        $this->assertNull(QaWalkFetcher::ownedBy('', 'paid_payment'));
        $this->assertCount(1, QaWalkFetcher::allOwnedBy('demo:2'));
        $this->assertSame(1, QaWalkFetcher::forget('demo:2'));
        $this->assertSame(2, QaWalkFetcher::query()->count(), 'the script\'s and demo:1\'s stay');

        $this->expectException(\Illuminate\Database\QueryException::class);
        $own('demo:1');
    }

    public function test_the_spec_never_serialises(): void
    {
        $fetcher = $this->fetcher($this->script('a'));

        $this->assertArrayNotHasKey('spec', $fetcher->toArray());
        $this->assertStringNotContainsString('status=paid', $fetcher->toJson());
        $this->assertSame(['model' => 'Payment', 'where' => 'status=paid'], $fetcher->fresh()->spec());
    }

    public function test_names_are_plain_words(): void
    {
        $this->assertTrue(QaWalkFetcher::validName('paid_payment'));
        $this->assertFalse(QaWalkFetcher::validName('record'), 'the raw grammar keyword is reserved');
        $this->assertFalse(QaWalkFetcher::validName('Paid Payment'));
        $this->assertFalse(QaWalkFetcher::validName('9lives'));
    }
}
