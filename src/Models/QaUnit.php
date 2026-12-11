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

    /**
     * v0.55.0 (Portify plan flow-tester-passes): a tester-facing story (a mini flow or a journey) told in scenes that
     * re-prove unit checks. It sits beside the tree, not inside it: its checks are linked in qa_flow_dependencies.
     */
    public const LEVEL_FLOW = 'flow';

    /**
     * v0.57.0 (Portify plan validation-walks-2026-12-11): a walk written to verify one change, run by its author. Beside
     * the tree like a flow, and never counted toward a suite's clearance.
     */
    public const LEVEL_VALIDATION = 'validation';

    public const LEVELS = [self::LEVEL_SUITE, self::LEVEL_FEATURE, self::LEVEL_UNIT, self::LEVEL_ATOMIC, self::LEVEL_FLOW, self::LEVEL_VALIDATION];

    protected $table = 'qa_units';

    protected $fillable = [
        'key', 'parent_key', 'level', 'kind', 'source', 'title', 'detail', 'fingerprint',
        'suite_key', 'feature_key', 'excluded_reason', 'retired_at',
        'description', 'audiences', 'edited_fields', 'edited_by', 'edited_at', 'spec', 'builds_on',
        'review_state', 'work_session_id',
    ];

    /**
     * Porter generated it (v0.15.0, work sessions): a draft until a reviewer approves it. A curated row (every other
     * source) has no review state at all.
     */
    public const SOURCE_GENERATED = 'generated';

    public const REVIEW_DRAFT = 'draft';

    public const REVIEW_APPROVED = 'approved';

    public const REVIEW_SENT_BACK = 'sent_back';

    public const REVIEW_RETIRED = 'retired';

    public const REVIEW_STATES = [self::REVIEW_DRAFT, self::REVIEW_APPROVED, self::REVIEW_SENT_BACK, self::REVIEW_RETIRED];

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

    /**
     * What a TESTER may see and test (v0.15.0): every curated row, and a generated one only once a reviewer approved it.
     * An admin reviewing drafts reads without this scope.
     */
    public function scopeVisibleToTesters(Builder $q): Builder
    {
        return $q->where(fn (Builder $w) => $w->whereNull('review_state')->orWhere('review_state', self::REVIEW_APPROVED));
    }

    public const CURATION_CURATED = 'curated';

    public const CURATION_DRAFT = 'draft';

    public const CURATION_PAUSED = 'paused';

    /**
     * How ready this node is to be tested (v0.22.0): `curated` (its checks were rewritten and walked), `draft` (a first
     * draft) or `paused` (set aside, with a note). Declared on the map as `curation` on an area or feature, read from
     * `detail`; a node that says nothing takes the nearest feature or suite above it that does, and with none the
     * product's `qa-kit.curation.default` (`curated` here, so a product that never declares one is unaffected).
     *
     * A unit or check takes its feature's state. A suite is `curated` only when every feature in it is, `paused` when it
     * says so, and otherwise `draft`. A generated row a reviewer approved counts as curated: it was reviewed.
     *
     * @return array{state: string, note: ?string, from: ?string}
     */
    public function curation(): array
    {
        if ($this->source === self::SOURCE_GENERATED && $this->review_state === self::REVIEW_APPROVED) {
            return ['state' => self::CURATION_CURATED, 'note' => null, 'from' => $this->key];
        }
        if ($this->level === self::LEVEL_SUITE) {
            return $this->suiteCuration();
        }
        $start = $this->level === self::LEVEL_FEATURE ? $this : null;
        if ($start === null) {
            $owner = $this->feature_key ?: $this->suite_key;
            $start = $owner !== null ? self::query()->where('key', $owner)->first() : null;
            if ($start !== null && $start->level === self::LEVEL_SUITE) {
                return self::declared($start) ?? self::defaultCuration();
            }
        }

        return $start !== null ? $start->featureCuration() : self::defaultCuration();
    }

    /** Whether a tester may claim this node: only a curated one (draft and paused are visible, not claimable). */
    public function isClaimable(): bool
    {
        return $this->curation()['state'] === self::CURATION_CURATED;
    }

    /** @return array{state: string, note: ?string, from: ?string} */
    private function featureCuration(): array
    {
        $node = $this;
        for ($depth = 0; $node !== null && $depth < 10; $depth++) {
            if (($found = self::declared($node)) !== null) {
                return $found;
            }
            $node = $node->parent_key !== null ? self::query()->where('key', $node->parent_key)->first() : null;
        }

        return self::defaultCuration();
    }

    /** @return array{state: string, note: ?string, from: ?string} */
    private function suiteCuration(): array
    {
        $own = self::declared($this);
        if ($own !== null && $own['state'] === self::CURATION_PAUSED) {
            return $own;
        }
        $features = self::query()->live()->where('level', self::LEVEL_FEATURE)->where('suite_key', $this->key)->get();
        if ($features->isEmpty()) {
            return $own ?? self::defaultCuration();
        }
        foreach ($features as $f) {
            if ($f->featureCuration()['state'] !== self::CURATION_CURATED) {
                return ['state' => self::CURATION_DRAFT, 'note' => 'Some of its features are still drafts: claim a curated feature instead.', 'from' => $this->key];
            }
        }

        return ['state' => self::CURATION_CURATED, 'note' => null, 'from' => $this->key];
    }

    /** @return array{state: string, note: ?string, from: ?string}|null */
    private static function declared(self $node): ?array
    {
        $detail = (array) $node->detail;
        $state = $detail['curation'] ?? null;

        return in_array($state, [self::CURATION_CURATED, self::CURATION_DRAFT, self::CURATION_PAUSED], true)
            ? ['state' => $state, 'note' => isset($detail['curation_note']) ? (string) $detail['curation_note'] : null, 'from' => $node->key]
            : null;
    }

    /** @return array{state: string, note: ?string, from: ?string} */
    private static function defaultCuration(): array
    {
        $state = (string) config('qa-kit.curation.default', self::CURATION_CURATED);

        return ['state' => in_array($state, [self::CURATION_CURATED, self::CURATION_DRAFT, self::CURATION_PAUSED], true) ? $state : self::CURATION_CURATED,
            'note' => null, 'from' => null];
    }

    /** Whether a tester may see this row (the same rule as {@see scopeVisibleToTesters}). */
    public function isVisibleToTesters(): bool
    {
        return $this->review_state === null || $this->review_state === self::REVIEW_APPROVED;
    }

    /**
     * A curated check always wins (v0.15.0): once a curated row exists under `$key`'s parent with the same title, or a
     * curated row now holds `$key` itself, any generated twin is retired, and so are its generated walks. Returns how many
     * rows were retired.
     */
    public static function retireGeneratedFor(string $key): int
    {
        $curated = self::query()->where('key', $key)->where(fn (Builder $w) => $w->whereNull('review_state'))->first();
        if ($curated === null) {
            return 0;
        }
        $twins = self::query()->live()->where('source', self::SOURCE_GENERATED)->where('key', '!=', $key)
            ->where('parent_key', $curated->parent_key)->where('title', $curated->title)->pluck('key');
        if ($twins->isEmpty()) {
            return 0;
        }
        $now = now();
        $n = self::query()->whereIn('key', $twins)->update(['review_state' => self::REVIEW_RETIRED, 'retired_at' => $now]);
        QaWalkScript::query()->whereIn('unit_key', $twins)->whereNull('retired_at')
            ->update(['review_state' => self::REVIEW_RETIRED, 'retired_at' => $now, 'retired_because' => 'a curated check replaced it']);

        return $n;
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
