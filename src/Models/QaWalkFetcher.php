<?php

namespace Shirahcan\QaKit\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A named read (`fetch`) or write (`make`) that belongs to ONE walk script (v0.36.0, Portify plan walk-named-fetchers 01,
 * owner 2026-12-06). A walk names it (`server fetch <name> ...`); no other walk can, and it is deleted with its script.
 * v0.40.0: or to ONE owner that is not a script (`owner_key`, script_id null), such as a product's demo.
 *
 * ⚠ `spec` IS SERVER-ONLY. It names the product's models and columns, which must never reach a browser, so it is
 * hidden from every serialisation; a product reads it through {@see self::spec()} on the server and nowhere else.
 */
class QaWalkFetcher extends Model
{
    use HasUuids;

    public const KIND_FETCH = 'fetch';

    public const KIND_MAKE = 'make';

    public const KINDS = [self::KIND_FETCH, self::KIND_MAKE];

    public const SOURCE_PORTER = 'porter';

    public const SOURCE_AUTHORED = 'authored';

    /** Lower-case words joined by underscores, starting with a letter: what a walk line can carry unambiguously. */
    public const NAME_PATTERN = '/^[a-z][a-z0-9_]{0,63}$/';

    /** Words a walk line already means something by: `server fetch record` is the raw grammar a fetcher replaces. */
    public const RESERVED = ['record'];

    protected $table = 'qa_walk_fetchers';

    /** A name a walk can carry: plain lower-case words, not a reserved word. A product also refuses its resources' names. */
    public static function validName(string $name): bool
    {
        return preg_match(self::NAME_PATTERN, $name) === 1 && ! in_array($name, self::RESERVED, true);
    }

    protected $fillable = ['script_id', 'owner_key', 'name', 'kind', 'purpose', 'spec', 'params', 'proof', 'source'];

    protected $casts = ['spec' => 'array', 'params' => 'array', 'proof' => 'array'];

    protected $hidden = ['spec'];

    public function script(): BelongsTo
    {
        return $this->belongsTo(QaWalkScript::class, 'script_id');
    }

    /** The server-side spec. Never put it in a response. */
    public function spec(): array
    {
        return (array) ($this->getAttribute('spec') ?? []);
    }

    /** This script's fetcher by name, or null. Never looks at another script's. */
    public static function named(QaWalkScript $script, string $name): ?self
    {
        return self::query()->where('script_id', $script->getKey())->where('name', $name)->first();
    }

    /**
     * v0.40.0: a fetcher owned by something that is not a script, by the key the product gave it (Portify: "demo:<id>").
     * Never looks at a script's fetchers or another owner's. The owner's product deletes them with it ({@see forget}).
     */
    public static function ownedBy(string $ownerKey, string $name): ?self
    {
        return $ownerKey === '' ? null : self::query()->whereNull('script_id')->where('owner_key', $ownerKey)->where('name', $name)->first();
    }

    /** @return \Illuminate\Database\Eloquent\Collection<int, self> every fetcher this owner holds */
    public static function allOwnedBy(string $ownerKey): \Illuminate\Database\Eloquent\Collection
    {
        return self::query()->whereNull('script_id')->where('owner_key', $ownerKey)->orderBy('name')->get();
    }

    /** Delete an owner's fetchers: what a product calls when the owner goes, since there is no foreign key to cascade. */
    public static function forget(string $ownerKey): int
    {
        return $ownerKey === '' ? 0 : self::query()->whereNull('script_id')->where('owner_key', $ownerKey)->delete();
    }
}
