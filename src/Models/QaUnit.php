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
    ];

    protected $casts = [
        'detail' => 'array',
        'retired_at' => 'datetime',
    ];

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
            self::LEVEL_FEATURE => $q->where('feature_key', $this->key),
            default => $q->where('suite_key', $this->key),
        };
    }
}
