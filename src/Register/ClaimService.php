<?php

namespace Shirahcan\QaKit\Register;

use Shirahcan\QaKit\Models\QaClaim;
use Shirahcan\QaKit\Models\QaRun;
use Shirahcan\QaKit\Models\QaUnit;

/**
 * A claim belongs to one phase (developer testing or UI/UX testing): a developer's claim never blocks a non-technical
 * tester, and the reverse, since the two groups test the same unit at different times.
 *
 * Who is testing what. A claim on a suite, feature or unit holds it together with everything inside it, so two testers
 * never pick up overlapping work: a claim conflicts with another tester's active claim on anything above it (its
 * unit, feature, suite) or below it (its units, its atomics).
 */
class ClaimService
{
    public function __construct(private ClaimExpiry $expiry) {}

    public function claim(string $key, string $testerId, string $phase = QaRun::PHASE_DEV): QaClaim
    {
        $unit = QaUnit::query()->live()->where('key', $key)->first();
        if ($unit === null) {
            throw new RegisterRefused("Nothing called {$key} is in the register.");
        }
        $days = $this->expiry->days();
        if (Phases::isPerson($phase) && ! Phases::hasUx($unit)) {
            throw new RegisterRefused("{$unit->title} is technical: it is finished once the developers pass it, so there is nothing in it for ".($phase === QaRun::PHASE_OVERSEER ? 'the overseer' : 'UI/UX testing').'.');
        }
        $other = $this->overlapping($unit, $phase)->where('tester_user_id', '!=', $testerId)->orderBy('expires_at')->first();
        if ($other !== null) {
            throw new RegisterRefused("{$other->unit_key} is claimed by {$other->tester_user_id} until {$other->expires_at->toDateTimeString()} (UTC).");
        }
        $mine = QaClaim::query()->active()->where('unit_key', $key)->where('tester_user_id', $testerId)->where('phase', $phase)->first();
        if ($mine !== null) {
            $mine->forceFill(['expires_at' => now()->addDays($days)])->save();

            return $mine;
        }

        return QaClaim::create(['unit_key' => $key, 'tester_user_id' => $testerId, 'phase' => $phase, 'claimed_at' => now(), 'expires_at' => now()->addDays($days)]);
    }

    /** @return int the claims released */
    public function release(string $key, string $testerId): int
    {
        return QaClaim::query()->active()->where('unit_key', $key)->where('tester_user_id', $testerId)->update(['released_at' => now()]);
    }

    /** @return list<array{unit_key: string, tester: string, phase: string, expires_at: string}> who holds this key, or anything above or below it, in either phase */
    public function holders(string $key): array
    {
        $unit = QaUnit::query()->where('key', $key)->first();
        if ($unit === null) {
            return [];
        }

        return $this->overlapping($unit)->orderBy('unit_key')->get()
            ->map(fn (QaClaim $c) => ['unit_key' => $c->unit_key, 'tester' => $c->tester_user_id, 'phase' => (string) $c->phase, 'expires_at' => $c->expires_at->toIso8601String()])
            ->all();
    }

    /** Active claims on this unit or anything above or below it; only one phase's when `$phase` is given. */
    private function overlapping(QaUnit $unit, ?string $phase = null)
    {
        // Everything above, through any depth of sub-features (v0.7.0).
        $above = array_values(array_filter(array_merge([$unit->key, $unit->feature_key, $unit->suite_key], $unit->ancestorKeys())));
        $column = match ($unit->level) {
            QaUnit::LEVEL_SUITE => 'suite_key',
            QaUnit::LEVEL_FEATURE => 'feature_key',
            QaUnit::LEVEL_UNIT => 'parent_key',
            default => null,
        };

        return QaClaim::query()->active()->when($phase !== null, fn ($q) => $q->where('phase', $phase))->where(function ($q) use ($above, $column, $unit) {
            $q->whereIn('unit_key', array_values(array_unique(array_filter($above))));
            if ($column !== null) {
                $below = $unit->level === QaUnit::LEVEL_FEATURE ? $unit->featureKeysBelow() : [$unit->key];
                $q->orWhereIn('unit_key', QaUnit::query()->whereIn($column, $below)->select('key'));
                if ($unit->level !== QaUnit::LEVEL_UNIT) {
                    // a feature's or suite's units (and sub-features) sit under it by parent_key too
                    $q->orWhereIn('unit_key', QaUnit::query()->whereIn('parent_key', $below)->select('key'));
                }
            }
        });
    }
}
