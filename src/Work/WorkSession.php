<?php

namespace Shirahcan\QaKit\Work;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

/**
 * A work session: an assistant working for one person on a goal, in turns, with an append-only log of every step (the
 * engine is pml-kit's WorkLoop). Shared from Portify, 2026-12-05. A product extends this to add its kinds, and names
 * its step model in {@see stepModel()}. Table name from `qa-kit.work.sessions_table`.
 *
 * @property string $id
 * @property string $kind
 * @property string|null $title
 * @property string $goal
 * @property array|null $scope
 * @property string $owner_user_id
 * @property string $status
 * @property array|null $waiting
 * @property int|null $allowance_calls
 * @property int|null $allowance_tokens
 * @property int $spent_calls
 * @property int $spent_tokens
 */
class WorkSession extends Model
{
    use HasUuids;

    /** The engine's statuses (pml-kit WorkLoop) that mean the session is still going. */
    public const OPEN = ['running', 'waiting_for_you', 'waiting_for_tab'];

    protected $fillable = ['kind', 'goal', 'title', 'scope', 'owner_user_id', 'status', 'waiting', 'allowance_calls', 'allowance_tokens', 'spent_calls', 'spent_tokens', 'paused_at'];

    protected $casts = [
        'scope' => 'array',
        'waiting' => 'array',
        'paused_at' => 'datetime',
        'allowance_calls' => 'integer',
        'allowance_tokens' => 'integer',
        'spent_calls' => 'integer',
        'spent_tokens' => 'integer',
    ];

    public function getTable(): string
    {
        return (string) config('qa-kit.work.sessions_table', 'qa_work_sessions');
    }

    /** @return class-string<WorkStep> the step model a product uses (its own subclass, so relations return it) */
    public static function stepModel(): string
    {
        return WorkStep::class;
    }

    public function steps(): HasMany
    {
        return $this->hasMany(static::stepModel(), 'session_id')->orderBy('seq');
    }

    public function isOpen(): bool
    {
        return in_array($this->status, self::OPEN, true);
    }

    /**
     * Appends one step to the log, strictly in order even when two writers race (an answer arriving while the job
     * writes): the session row is locked while the next number is taken.
     *
     * @param  array{type: string, tool?: ?string, summary: string, data?: array<string, mixed>|null}  $step
     */
    public function appendStep(array $step): WorkStep
    {
        $model = static::stepModel();

        return DB::transaction(function () use ($step, $model) {
            static::query()->whereKey($this->getKey())->lockForUpdate()->first();
            $seq = (int) $model::query()->where('session_id', $this->getKey())->max('seq') + 1;

            return $model::create([
                'session_id' => $this->getKey(),
                'seq' => $seq,
                'type' => $step['type'],
                'tool' => $step['tool'] ?? null,
                'summary' => $step['summary'],
                'data' => $step['data'] ?? null,
                'created_at' => now(),
            ]);
        });
    }
}
