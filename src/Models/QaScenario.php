<?php

namespace Shirahcan\QaKit\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

/**
 * A test scenario: what to do and what must be true. Its content lives in versions, which are never edited; a change
 * is a new version, so a run always knows exactly which steps and checks it ran.
 */
class QaScenario extends Model
{
    use HasUuids;

    public const STATUS_DRAFT = 'draft';

    public const STATUS_APPROVED = 'approved';

    public const STATUS_RETIRED = 'retired';

    public const STATUSES = [self::STATUS_DRAFT, self::STATUS_APPROVED, self::STATUS_RETIRED];

    public const ORIGIN_IMPORTED = 'imported';

    public const ORIGIN_PORTER = 'porter';

    public const ORIGIN_HUMAN = 'human';

    public const PRIORITIES = ['P0', 'P1', 'P2', 'P3'];

    protected $table = 'qa_scenarios';

    protected $fillable = ['key', 'title', 'status', 'origin', 'priority', 'meta', 'current_version_id', 'needs_review', 'drafting_pending', 'drafting_error'];

    protected $casts = ['meta' => 'array', 'needs_review' => 'boolean', 'drafting_pending' => 'boolean'];

    public function versions(): HasMany
    {
        return $this->hasMany(QaScenarioVersion::class, 'scenario_id')->orderBy('version');
    }

    public function currentVersion(): BelongsTo
    {
        return $this->belongsTo(QaScenarioVersion::class, 'current_version_id');
    }

    /**
     * Saves new steps, checks and covered units as the next version and makes it current, in one transaction.
     *
     * @param  list<string>  $steps
     * @param  list<string>  $checks
     * @param  list<string>  $unitKeys  the atomic (or unit) keys this version covers
     */
    public function revise(array $steps, array $checks, ?string $authorId, ?string $note, array $unitKeys): QaScenarioVersion
    {
        return DB::transaction(function () use ($steps, $checks, $authorId, $note, $unitKeys) {
            $next = (int) $this->versions()->max('version') + 1;
            $version = QaScenarioVersion::create([
                'scenario_id' => $this->getKey(),
                'version' => $next,
                'steps' => array_values($steps),
                'checks' => array_values($checks),
                'author_user_id' => $authorId,
                'change_note' => $note,
                'created_at' => now(),
            ]);
            $version->linkUnits($unitKeys);
            $this->forceFill(['current_version_id' => $version->getKey(), 'needs_review' => false])->save();

            return $version;
        });
    }
}
