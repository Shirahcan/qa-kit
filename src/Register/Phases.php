<?php

namespace Shirahcan\QaKit\Register;

use Illuminate\Support\Facades\DB;
use Shirahcan\QaKit\Models\QaUnit;

/**
 * The two testing phases. DEVELOPER testing covers every check; UI/UX testing (the non-technical group) covers only the
 * checks a person sees, the unit kinds in `qa-kit.ux_kinds`, and only after the developers passed them. One place
 * decides which checks belong to UI/UX, so claims, runs, coverage and "what should I test" never disagree.
 */
final class Phases
{
    /** @return list<string> */
    public static function uxKinds(): array
    {
        return array_values((array) config('qa-kit.ux_kinds', []));
    }

    /** Whether a unit (or anything inside a suite or feature) has checks for UI/UX testing. */
    public static function hasUx(QaUnit $unit): bool
    {
        if (in_array($unit->kind, self::uxKinds(), true)) {
            return true;
        }

        return in_array($unit->level, [QaUnit::LEVEL_SUITE, QaUnit::LEVEL_FEATURE], true)
            && $unit->atomics()->whereIn('qa_units.kind', self::uxKinds())->exists();
    }

    /**
     * @param  list<string>  $keys
     * @return list<string> the keys a person sees
     */
    public static function uxKeys(array $keys): array
    {
        if ($keys === []) {
            return [];
        }

        return QaUnit::query()->whereIn('key', $keys)->whereIn('kind', self::uxKinds())->orderBy('key')->pluck('key')->all();
    }

    /**
     * @param  list<string>  $keys
     * @return list<string> the keys with no current pass in the phase
     */
    public static function untested(array $keys, string $phase): array
    {
        if ($keys === []) {
            return [];
        }
        $passed = DB::table('qa_coverage')->whereIn('unit_key', $keys)->where('phase', $phase)->where('stale', false)->pluck('unit_key')->all();

        return array_values(array_diff($keys, $passed));
    }
}
