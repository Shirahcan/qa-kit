<?php

namespace Shirahcan\QaKit\Generate;

use Illuminate\Support\Collection;

/**
 * The judge's flags and what became of them (v0.32.0, owner 2026-12-05, plan porter-resource-memory 18a): judge flags ->
 * the worker attempts a fix -> if the worker reports it cannot, the flag is maintained; if it claims a fix, the judge
 * replays the flag. Every move is checked here, so no caller can skip a step.
 */
final class FlagLedger
{
    /** Replays a flag may fail before it is maintained for a person, so the loop always ends. */
    public const CEILING = 3;

    /**
     * @param  list<array{line?: int|null, claim: string}>  $findings
     * @return Collection<int, QaAuditFlag>
     */
    public function open(string $sessionId, string $subject, array $findings, ?int $auditSeq = null): Collection
    {
        return collect($findings)
            ->filter(fn ($f) => trim((string) ($f['claim'] ?? '')) !== '')
            ->map(fn ($f) => QaAuditFlag::query()->create([
                'session_id' => $sessionId, 'subject' => $subject, 'line' => isset($f['line']) ? (int) $f['line'] : null,
                'claim' => trim((string) $f['claim']), 'status' => QaAuditFlag::OPEN, 'opened_audit_seq' => $auditSeq,
            ]))->values();
    }

    /**
     * The worker's answer to one open flag: `fixed` (what it changed) or `cannot_fix` (why). A cannot-fix flag is
     * maintained at once: the judge's words stand.
     */
    public function answer(int $flagId, string $answer, string $note): QaAuditFlag
    {
        $flag = QaAuditFlag::query()->findOrFail($flagId);
        if ($flag->status !== QaAuditFlag::OPEN) {
            throw new \InvalidArgumentException("Flag {$flagId} is {$flag->status}, not open: only an open flag can be answered.");
        }
        if (trim($note) === '') {
            throw new \InvalidArgumentException('Say what you changed, or why it cannot be fixed.');
        }
        $flag->update(match ($answer) {
            'fixed' => ['status' => QaAuditFlag::FIX_CLAIMED, 'worker_note' => trim($note)],
            'cannot_fix' => ['status' => QaAuditFlag::MAINTAINED, 'worker_note' => trim($note)],
            default => throw new \InvalidArgumentException("\"{$answer}\" is not an answer: use fixed or cannot_fix."),
        });

        return $flag;
    }

    /**
     * The judge's replay of one claimed fix. Resolved -> verified. Not resolved -> open again, or maintained once the
     * flag has failed CEILING replays.
     */
    public function settle(int $flagId, bool $resolved, string $note, ?int $auditSeq = null): QaAuditFlag
    {
        $flag = QaAuditFlag::query()->findOrFail($flagId);
        if ($flag->status !== QaAuditFlag::FIX_CLAIMED) {
            throw new \InvalidArgumentException("Flag {$flagId} is {$flag->status}: only a claimed fix is replayed.");
        }
        $rounds = $flag->rounds + 1;
        $status = $resolved ? QaAuditFlag::VERIFIED : ($rounds >= self::CEILING ? QaAuditFlag::MAINTAINED : QaAuditFlag::OPEN);
        $flag->update(['status' => $status, 'replay_note' => trim($note), 'rounds' => $rounds,
            'closed_audit_seq' => $status === QaAuditFlag::OPEN ? null : $auditSeq]);

        return $flag;
    }

    /**
     * A LATER audit cleared what a maintained flag held (v0.34.0, Portify G56 2026-12-05: a whole-walk flag maintained
     * at round 3 kept a replay note naming lines that were then fixed and verified, so the reviewer read a stale
     * complaint beside a correct walk). Maintained -> verified, with the later audit's words; the worker's note and
     * the rounds stay, so the trail still shows it once stood. Only a maintained flag can be superseded.
     */
    public function supersede(int $flagId, string $note, ?int $auditSeq = null): QaAuditFlag
    {
        $flag = QaAuditFlag::query()->findOrFail($flagId);
        if ($flag->status !== QaAuditFlag::MAINTAINED) {
            throw new \InvalidArgumentException("Flag {$flagId} is {$flag->status}: only a maintained flag is superseded by a later audit.");
        }
        if (trim($note) === '') {
            throw new \InvalidArgumentException('Say what the later audit found.');
        }
        $flag->update(['status' => QaAuditFlag::VERIFIED, 'replay_note' => trim($note), 'closed_audit_seq' => $auditSeq]);

        return $flag;
    }

    /** @return Collection<int, QaAuditFlag> every flag of the subject, oldest first */
    public function of(string $sessionId, string $subject): Collection
    {
        return QaAuditFlag::query()->where('session_id', $sessionId)->where('subject', $subject)->orderBy('id')->get();
    }

    /** @return Collection<int, QaAuditFlag> */
    public function withStatus(string $sessionId, string $subject, string $status): Collection
    {
        return $this->of($sessionId, $subject)->where('status', $status)->values();
    }
}
