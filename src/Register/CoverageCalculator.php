<?php

namespace Shirahcan\QaKit\Register;

use Shirahcan\QaKit\Models\QaRun;
use Shirahcan\QaKit\Models\QaUnit;

/**
 * Per phase: developer coverage counts every check; UI/UX coverage counts only the checks a person sees
 * (`qa-kit.ux_kinds`).
 *
 * How much of a suite, feature or unit is tested: the share of its live, non-excluded atomic units with a current
 * (not stale) pass. Counted in SQL, never by loading the tree.
 */
class CoverageCalculator
{
    /** @return array{key: string, total: int, covered: int, percent: float, uncovered: list<string>} */
    public function for(string $key, int $uncoveredLimit = 50, string $phase = QaRun::PHASE_DEV): array
    {
        $unit = QaUnit::query()->where('key', $key)->first();
        if ($unit === null) {
            throw new RegisterRefused("Nothing called {$key} is in the register.");
        }
        $atomics = $unit->atomics()->whereNull('qa_units.retired_at')->whereNull('qa_units.excluded_reason')
            ->when($phase === QaRun::PHASE_UX, fn ($q) => $q->whereIn('qa_units.kind', Phases::uxKinds()));
        $total = (clone $atomics)->count();
        $covered = (clone $atomics)->whereIn('qa_units.key', fn ($q) => $q->select('unit_key')->from('qa_coverage')->where('phase', $phase)->where('stale', false))->count();
        $uncovered = (clone $atomics)->whereNotIn('qa_units.key', fn ($q) => $q->select('unit_key')->from('qa_coverage')->where('phase', $phase)->where('stale', false))
            ->orderBy('qa_units.key')->limit($uncoveredLimit)->pluck('qa_units.key')->all();

        return ['key' => $key, 'total' => $total, 'covered' => $covered, 'percent' => $total > 0 ? round(100 * $covered / $total, 1) : 0.0, 'uncovered' => $uncovered];
    }
}
