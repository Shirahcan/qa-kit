<?php

namespace Shirahcan\QaKit\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * The BWL script for one behaviour check's spec (its unit fingerprint): written once (by Porter, or by a person), then
 * replayed with no AI. A spec that changes has a new fingerprint, so its old script is simply never picked again.
 * A script Porter repaired after a target stopped resolving is marked `needs_review`.
 */
class QaWalkScript extends Model
{
    use HasUuids;

    public const SOURCE_PORTER = 'porter';

    public const SOURCE_PERSON = 'person';

    protected $table = 'qa_walk_scripts';

    protected $fillable = ['unit_key', 'fingerprint', 'engine', 'script', 'source', 'needs_review', 'written_by'];

    protected $casts = ['needs_review' => 'boolean'];

    /**
     * The newest script for this check's current spec on this engine, or null. A tab walk clicks what a person sees; a
     * server walk calls the same routes (`call`), so each engine has its own script.
     */
    public static function current(QaUnit $check, string $engine = QaWalk::ENGINE_TAB): ?self
    {
        return self::query()->where('unit_key', $check->key)->where('fingerprint', (string) $check->fingerprint)
            ->where(fn ($q) => $q->where('engine', $engine)->orWhereNull('engine'))->latest()->first();
    }
}
