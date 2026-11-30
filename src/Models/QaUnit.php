<?php

namespace Shirahcan\QaKit\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One node of the register's tree: a suite, a feature, a unit, or an ATOMIC unit (the smallest separately checkable
 * fact). Keys are stable and hierarchical: an atomic unit's key is its unit's key plus `#...`, so every atomic of a
 * unit is found by key prefix.
 *
 * @property string $key
 * @property ?string $parent_key
 * @property string $level
 */
class QaUnit extends Model
{
    use HasUuids;

    public const LEVEL_SUITE = 'suite';

    public const LEVEL_FEATURE = 'feature';

    public const LEVEL_UNIT = 'unit';

    public const LEVEL_ATOMIC = 'atomic';

    public const LEVELS = [self::LEVEL_SUITE, self::LEVEL_FEATURE, self::LEVEL_UNIT, self::LEVEL_ATOMIC];

    protected $table = 'qa_units';

    protected $fillable = [
        'key', 'parent_key', 'level', 'kind', 'source', 'title', 'detail', 'fingerprint',
        'suite_key', 'feature_key', 'excluded_reason', 'retired_at',
        'description', 'audiences', 'edited_fields', 'edited_by', 'edited_at', 'spec', 'builds_on',
    ];

    /** A check that says what a feature must DO (v0.8.0): it carries a spec and may build on other checks. */
    public const KIND_BEHAVIOUR = 'behaviour';

    /** What a behaviour check's expectations can be about; a runner knows how to check each. */
    public const EXPECT_KINDS = ['http', 'record', 'notification', 'email', 'banner', 'visible', 'toast', 'console'];

    /** Who a node is for. A map node names one or more; a code unit inherits its feature's. */
    public const AUDIENCES = ['client', 'consultant', 'employer', 'admin', 'partner', 'co_counsel', 'sponsor', 'guest'];

    /** The fields an admin can edit; an edited one is never overwritten by an extract. */
    public const EDITABLE = ['title', 'description', 'audiences', 'parent_key', 'spec', 'builds_on'];

    protected $casts = [
        'detail' => 'array',
        'retired_at' => 'datetime',
        'audiences' => 'array',
        'edited_fields' => 'array',
        'edited_at' => 'datetime',
        'spec' => 'array',
        'builds_on' => 'array',
    ];

    public function isBehaviour(): bool
    {
        return $this->kind === self::KIND_BEHAVIOUR;
    }

    public function scopeLive(Builder $q): Builder
    {
        return $q->whereNull('retired_at');
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_key', 'key');
    }

    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_key', 'key');
    }

    /**
     * The atomic units under this node: for a unit, its own `#` atomics; for a feature or suite, every atomic of the
     * units assigned to it.
     */
    public function atomics(): Builder
    {
        $q = self::query()->where('level', self::LEVEL_ATOMIC);

        return match ($this->level) {
            self::LEVEL_ATOMIC => $q->where('key', $this->key),
            self::LEVEL_UNIT => $q->where('parent_key', $this->key),
            self::LEVEL_FEATURE => $q->whereIn('feature_key', $this->featureKeysBelow()),
            default => $q->where('suite_key', $this->key),
        };
    }

    /** Whether an admin edited this field (an extract leaves it alone). */
    public function edited(string $field): bool
    {
        return in_array($field, (array) $this->edited_fields, true);
    }

    /**
     * This feature and every sub-feature under it, at any depth (features nest, v0.7.0).
     *
     * @return list<string>
     */
    public function featureKeysBelow(): array
    {
        $all = [$this->key];
        $frontier = [$this->key];
        for ($depth = 0; $frontier !== [] && $depth < 8; $depth++) {
            $frontier = self::query()->where('level', self::LEVEL_FEATURE)->whereIn('parent_key', $frontier)
                ->whereNotIn('key', $all)->pluck('key')->all();
            $all = array_merge($all, $frontier);
        }

        return $all;
    }

    /**
     * Every node above this one, nearest first (unit, sub-feature, feature, suite).
     *
     * @return list<string>
     */
    public function ancestorKeys(): array
    {
        $keys = [];
        $parent = $this->parent_key;
        for ($depth = 0; $parent !== null && $depth < 10 && ! in_array($parent, $keys, true); $depth++) {
            $keys[] = $parent;
            $parent = self::query()->where('key', $parent)->value('parent_key');
        }

        return $keys;
    }
}
