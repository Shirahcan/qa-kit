<?php

namespace Shirahcan\QaKit\Register;

use Shirahcan\QaKit\Models\QaClaim;
use Shirahcan\QaKit\Models\QaUnit;

/**
 * Who is testing what. A claim on a suite, feature or unit holds it together with everything inside it, so two testers
 * never pick up overlapping work: a claim conflicts with another tester's active claim on anything above it (its
 * unit, feature, suite) or below it (its units, its atomics).
 */
class ClaimService
{
    public function __construct(private ClaimExpiry $expiry) {}

    public function claim(string $key, string $testerId): QaClaim
    {
        $unit = QaUnit::query()->live()->where('key', $key)->first();
        if ($unit === null) {
            throw new RegisterRefused("Nothing called {$key} is in the register.");
        }
        $days = $this->expiry->days();
        $other = $this->overlapping($unit)->where('tester_user_id', '!=', $testerId)->orderBy('expires_at')->first();
        if ($other !== null) {
            throw new RegisterRefused("{$other->unit_key} is claimed by {$other->tester_user_id} until {$other->expires_at->toDateTimeString()} (UTC).");
        }
        $mine = QaClaim::query()->active()->where('unit_key', $key)->where('tester_user_id', $testerId)->first();
        if ($mine !== null) {
            $mine->forceFill(['expires_at' => now()->addDays($days)])->save();

            return $mine;
        }

        return QaClaim::create(['unit_key' => $key, 'tester_user_id' => $testerId, 'claimed_at' => now(), 'expires_at' => now()->addDays($days)]);
    }

    /** @return int the claims released */
    public function release(string $key, string $testerId): int
    {
        return QaClaim::query()->active()->where('unit_key', $key)->where('tester_user_id', $testerId)->update(['released_at' => now()]);
    }

    /** @return list<array{unit_key: string, tester: string, expires_at: string}> who holds this key, or anything above or below it */
    public function holders(string $key): array
    {
        $unit = QaUnit::query()->where('key', $key)->first();
        if ($unit === null) {
            return [];
        }

        return $this->overlapping($unit)->orderBy('unit_key')->get()
            ->map(fn (QaClaim $c) => ['unit_key' => $c->unit_key, 'tester' => $c->tester_user_id, 'expires_at' => $c->expires_at->toIso8601String()])
            ->all();
    }

    private function overlapping(QaUnit $unit)
    {
        $above = array_values(array_filter([$unit->key, $unit->parent_key, $unit->feature_key, $unit->suite_key]));
        if ($unit->level === QaUnit::LEVEL_ATOMIC && $unit->parent_key !== null) {
            $above[] = QaUnit::query()->where('key', $unit->parent_key)->value('parent_key');
        }
        $column = match ($unit->level) {
            QaUnit::LEVEL_SUITE => 'suite_key',
            QaUnit::LEVEL_FEATURE => 'feature_key',
            QaUnit::LEVEL_UNIT => 'parent_key',
            default => null,
        };

        return QaClaim::query()->active()->where(function ($q) use ($above, $column, $unit) {
            $q->whereIn('unit_key', array_values(array_unique(array_filter($above))));
            if ($column !== null) {
                $q->orWhereIn('unit_key', QaUnit::query()->where($column, $unit->key)->select('key'));
                if ($unit->level !== QaUnit::LEVEL_UNIT) {
                    // a feature's or suite's units sit under it by parent_key too
                    $q->orWhereIn('unit_key', QaUnit::query()->where('parent_key', $unit->key)->select('key'));
                }
            }
        });
    }
}
