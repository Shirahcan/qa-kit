<?php

namespace Shirahcan\QaKit\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** One attempt at one scenario version, by a person or by Porter's browser runner, ending in a verdict. */
class QaRun extends Model
{
    use HasUuids;

    /** Developer testing: every unit. */
    public const PHASE_DEV = 'dev';

    /** UI/UX testing by the non-technical group: what a person sees, after the developers passed it. */
    public const PHASE_UX = 'ux';

    /** The overseer pass (testing meeting 2026-12-02): the whole flow's logic and simplicity, after the non-technical pass. */
    public const PHASE_OVERSEER = 'overseer';

    public const PHASES = [self::PHASE_DEV, self::PHASE_UX, self::PHASE_OVERSEER];

    public const RUNNER_HUMAN = 'human';

    public const RUNNER_PORTER_BROWSER = 'porter_browser';

    public const PASSED = 'passed';

    public const FAILED = 'failed';

    public const ABANDONED = 'abandoned';

    public const VERDICTS = [self::PASSED, self::FAILED, self::ABANDONED];

    protected $table = 'qa_runs';

    protected $fillable = ['scenario_version_id', 'tester_user_id', 'phase', 'runner', 'setup', 'commit', 'started_at', 'finished_at', 'verdict', 'notes', 'finding_id'];

    protected $casts = ['setup' => 'array', 'started_at' => 'datetime', 'finished_at' => 'datetime'];

    public function scenarioVersion(): BelongsTo
    {
        return $this->belongsTo(QaScenarioVersion::class, 'scenario_version_id');
    }

    public function evidence(): HasMany
    {
        return $this->hasMany(QaRunEvidence::class, 'run_id');
    }

    public function scopeOpen(Builder $q): Builder
    {
        return $q->whereNull('finished_at');
    }

    public function isOpen(): bool
    {
        return $this->finished_at === null;
    }

    /** @return list<string> the unit keys this run's evidence exercised */
    public function exercisedKeys(): array
    {
        return $this->evidence()->whereNotNull('unit_key')->distinct()->orderBy('unit_key')->pluck('unit_key')->all();
    }
}
