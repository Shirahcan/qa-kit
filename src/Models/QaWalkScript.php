<?php

namespace Shirahcan\QaKit\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * The BWL script for one behaviour check's spec (its unit fingerprint): written once (by Porter, or by a person), then
 * replayed with no AI. A spec that changes has a new fingerprint, so its old script is simply never picked again.
 * A script Porter repaired after a target stopped resolving is marked `needs_review`. A script that was itself wrong (a
 * step the walk tooling refused) is retired: never picked again, and the next write is told why ({@see self::lastRetired()}).
 */
class QaWalkScript extends Model
{
    use HasUuids;

    public const SOURCE_PORTER = 'porter';

    public const SOURCE_PERSON = 'person';

    /**
     * Written from the product's code by a developer and proven once, committed as a file and loaded by the product
     * (2026-12-02: "a tester must never debug a walk"). Trusted like a person's, and preferred over anything Porter
     * wrote for the same spec.
     */
    public const SOURCE_AUTHORED = 'authored';

    protected $table = 'qa_walk_scripts';

    /** `review_state` and `work_session_id` (v0.15.0): a walk Porter generated, with the states on {@see QaUnit}. */
    protected $fillable = ['unit_key', 'fingerprint', 'engine', 'script', 'source', 'needs_review', 'written_by', 'retired_at', 'retired_because', 'review_state', 'work_session_id'];

    protected $casts = ['needs_review' => 'boolean', 'retired_at' => 'datetime'];

    /**
     * The newest script for this check's current spec on this engine, or null. A tab walk clicks what a person sees; a
     * server walk calls the same routes (`call`), so each engine has its own script.
     */
    public static function current(QaUnit $check, string $engine = QaWalk::ENGINE_TAB): ?self
    {
        $live = self::query()->where('unit_key', $check->key)->where('fingerprint', (string) $check->fingerprint)
            ->where(fn ($q) => $q->where('engine', $engine)->orWhereNull('engine'))->whereNull('retired_at');

        // An authored walk for this spec wins over anything Porter wrote since.
        return (clone $live)->where('source', self::SOURCE_AUTHORED)->latest()->first() ?? $live->latest()->first();
    }

    /** The script most recently retired for this check's spec on this engine: what the next write repairs. */
    public static function lastRetired(QaUnit $check, string $engine = QaWalk::ENGINE_TAB): ?self
    {
        return self::query()->where('unit_key', $check->key)->where('fingerprint', (string) $check->fingerprint)
            ->where(fn ($q) => $q->where('engine', $engine)->orWhereNull('engine'))->whereNotNull('retired_at')->latest('retired_at')->first();
    }

    /**
     * A script's fetchers go with it, on any database: the foreign key cascades on MySQL, and this covers a connection
     * running without foreign keys (SQLite as the kit's tests use it), so "dropped with the walk" never depends on one.
     */
    protected static function booted(): void
    {
        static::deleting(fn (self $script) => $script->fetchers()->delete());
    }

    /** This script's own named fetchers (v0.36.0): private to it and deleted with it. */
    public function fetchers(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(QaWalkFetcher::class, 'script_id');
    }

    /** Never replay this script again; $because (line and reason) is what the next write is told to repair. */
    public function retire(string $because): void
    {
        $this->forceFill(['retired_at' => now(), 'retired_because' => mb_substr($because, 0, 2000)])->save();
    }
}
