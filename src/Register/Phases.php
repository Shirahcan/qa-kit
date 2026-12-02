<?php

namespace Shirahcan\QaKit\Register;

use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\DB;
use Shirahcan\QaKit\Models\QaRun;
use Shirahcan\QaKit\Models\QaUnit;

/**
 * The two testing phases. DEVELOPER testing covers every check; UI/UX testing (the non-technical group) covers only the
 * checks a person sees, and only after the developers passed them. One place decides which checks belong to UI/UX, so
 * claims, runs, coverage and "what should I test" never disagree.
 *
 * `qa-kit.ux_kinds` names PART kinds (a page, a journey step, an email). A check belongs to UI/UX when its part is one
 * of them: a page's states and roles, a step's states and signers, an email's variables. A check's own kind
 * (`page_state`, `email_variable`) is not what decides it.
 */
final class Phases
{
    /**
     * Whether a phase is tested by a PERSON looking at the product (UI/UX, then the overseer): both cover only the checks
     * a person sees. One answer, so claims, runs and coverage never disagree about the overseer.
     */
    public static function isPerson(string $phase): bool
    {
        return in_array($phase, [QaRun::PHASE_UX, QaRun::PHASE_OVERSEER], true);
    }

    /** The phase that must pass first: UI/UX after the developers, the overseer after UI/UX. */
    public static function previous(string $phase): ?string
    {
        return match ($phase) {
            QaRun::PHASE_UX => QaRun::PHASE_DEV,
            QaRun::PHASE_OVERSEER => QaRun::PHASE_UX,
            default => null,
        };
    }

    /** @return list<string> */
    public static function uxKinds(): array
    {
        return array_values((array) config('qa-kit.ux_kinds', []));
    }

    /**
     * Narrows a qa_units query to the units and checks a person sees: a unit whose kind is a UI/UX kind, or a check whose
     * part's is.
     */
    public static function whereUx(EloquentBuilder|QueryBuilder $q, string $table = 'qa_units'): EloquentBuilder|QueryBuilder
    {
        $kinds = self::uxKinds();

        return $q->where(fn ($w) => $w->whereIn("{$table}.kind", $kinds)
            ->orWhereIn("{$table}.parent_key", DB::table('qa_units as ux_part')->whereIn('ux_part.kind', $kinds)->select('ux_part.key')));
    }

    /** Whether a unit (or anything inside an area or feature) has checks for UI/UX testing. */
    public static function hasUx(QaUnit $unit): bool
    {
        if (in_array($unit->kind, self::uxKinds(), true)) {
            return true;
        }
        if ($unit->level === QaUnit::LEVEL_ATOMIC) {
            return $unit->parent_key !== null && QaUnit::query()->where('key', $unit->parent_key)->whereIn('kind', self::uxKinds())->exists();
        }

        return in_array($unit->level, [QaUnit::LEVEL_SUITE, QaUnit::LEVEL_FEATURE], true)
            && self::whereUx($unit->atomics())->exists();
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

        return self::whereUx(QaUnit::query()->whereIn('qa_units.key', $keys))->orderBy('qa_units.key')->pluck('qa_units.key')->all();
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
