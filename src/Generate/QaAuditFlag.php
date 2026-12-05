<?php

namespace Shirahcan\QaKit\Generate;

use Illuminate\Database\Eloquent\Model;

/**
 * One finding of the independent judge on a generated walk or demo (v0.32.0, plan porter-resource-memory 18a).
 *
 * open -> fix_claimed (the worker changed the walk) -> verified (the judge's replay agrees) or open again (it does not)
 * open -> maintained (the worker cannot fix it, or the replay ceiling was reached): the judge's words stand and a person
 * reviews them beside the worker's reason.
 *
 * @property int $id
 * @property string $session_id
 * @property string $subject
 * @property int|null $line
 * @property bool $step_removed the worker's fix deleted the flagged step
 * @property string $claim
 * @property string $status
 * @property string|null $worker_note
 * @property string|null $replay_note
 * @property int $rounds
 */
class QaAuditFlag extends Model
{
    public const OPEN = 'open';

    public const FIX_CLAIMED = 'fix_claimed';

    public const VERIFIED = 'verified';

    public const MAINTAINED = 'maintained';

    protected $table = 'qa_audit_flags';

    protected $fillable = ['session_id', 'subject', 'line', 'step_removed', 'claim', 'status', 'worker_note', 'replay_note', 'rounds', 'opened_audit_seq', 'closed_audit_seq'];

    protected $casts = ['line' => 'integer', 'step_removed' => 'boolean', 'rounds' => 'integer', 'opened_audit_seq' => 'integer', 'closed_audit_seq' => 'integer'];

    public function settled(): bool
    {
        return in_array($this->status, [self::VERIFIED, self::MAINTAINED], true);
    }

    /** @return array<string, mixed> what a worker, a judge and a reviewer are shown */
    public function view(): array
    {
        return ['id' => $this->id, 'line' => $this->line, 'step_removed' => (bool) $this->step_removed, 'claim' => $this->claim, 'status' => $this->status,
            'worker_note' => $this->worker_note, 'replay_note' => $this->replay_note, 'rounds' => $this->rounds];
    }
}
