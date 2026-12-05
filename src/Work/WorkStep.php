<?php

namespace Shirahcan\QaKit\Work;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One step of a work session's log: what the assistant needed, what came back, what it said or asked, and what the
 * person answered or decided. Append-only; {@see WorkSession::appendStep()} numbers them. Shared from Portify,
 * 2026-12-05. Table name from `qa-kit.work.steps_table`.
 *
 * @property int $seq
 * @property string $type
 * @property string|null $tool
 * @property string $summary
 * @property array|null $data
 */
class WorkStep extends Model
{
    public const UPDATED_AT = null;

    public const TYPES = ['need', 'result', 'refused', 'say', 'question', 'answer', 'proposal', 'decision', 'error'];

    protected $fillable = ['session_id', 'seq', 'type', 'tool', 'summary', 'data', 'created_at'];

    protected $casts = ['data' => 'array', 'seq' => 'integer', 'created_at' => 'datetime'];

    public function getTable(): string
    {
        return (string) config('qa-kit.work.steps_table', 'qa_work_steps');
    }

    /** @return class-string<WorkSession> the session model a product uses */
    public static function sessionModel(): string
    {
        return WorkSession::class;
    }

    public function session(): BelongsTo
    {
        return $this->belongsTo(static::sessionModel(), 'session_id');
    }
}
