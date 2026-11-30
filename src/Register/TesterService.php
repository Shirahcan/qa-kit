<?php

namespace Shirahcan\QaKit\Register;

use Shirahcan\QaKit\Models\QaClaim;
use Shirahcan\QaKit\Models\QaTester;

/**
 * Who tests, and in which group. The product decides WHO may be a tester (Portify: its admins); this keeps the list.
 * Moving someone to the other group, or removing them, releases their claims: a claim was made for one phase.
 */
class TesterService
{
    public function set(string $userId, string $group, ?string $addedBy = null): QaTester
    {
        if (! in_array($group, QaTester::GROUPS, true)) {
            throw new RegisterRefused("A tester is a developer or a non-technical tester, not {$group}.");
        }
        $tester = QaTester::query()->where('user_id', $userId)->first();
        if ($tester !== null && $tester->group !== $group) {
            $this->releaseClaims($userId);
        }

        return QaTester::query()->updateOrCreate(['user_id' => $userId], ['group' => $group] + ($tester === null ? ['added_by' => $addedBy] : []));
    }

    /** @return bool whether they were a tester */
    public function remove(string $userId): bool
    {
        $this->releaseClaims($userId);

        return QaTester::query()->where('user_id', $userId)->delete() > 0;
    }

    public function find(string $userId): ?QaTester
    {
        return QaTester::query()->where('user_id', $userId)->first();
    }

    /** The asker's tester record, or a refusal that says where to be added. */
    public function require(string $userId, string $howToBeAdded): QaTester
    {
        return $this->find($userId) ?? throw new RegisterRefused("You are not on the testers list yet. {$howToBeAdded}");
    }

    private function releaseClaims(string $userId): void
    {
        QaClaim::query()->active()->where('tester_user_id', $userId)->update(['released_at' => now()]);
    }
}
