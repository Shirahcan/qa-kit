<?php

namespace Shirahcan\QaKit\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * A person who tests, and their group. One group each: DEVELOPERS test everything first; NON-TECHNICAL testers then try
 * what a person sees (pages, journey steps, emails), and only once the developers passed it. The group decides the phase
 * of every claim and run they make, and what they are shown when they ask what to test.
 */
class QaTester extends Model
{
    use HasUuids;

    public const DEVELOPER = 'developer';

    public const NON_TECHNICAL = 'non_technical';

    /** Overseers test last, after the non-technical group, for the whole flow's logic and simplicity. */
    public const OVERSEER = 'overseer';

    public const GROUPS = [self::DEVELOPER, self::NON_TECHNICAL, self::OVERSEER];

    protected $table = 'qa_testers';

    protected $fillable = ['user_id', 'group', 'added_by', 'audiences'];

    /** v0.55.1 (Portify plan flow-tester-passes): the audiences whose flows a tester takes; null takes them all. */
    protected $casts = ['audiences' => 'array'];

    /** Whether this tester takes the flows of an audience (none chosen = every audience). */
    public function takes(string $audience): bool
    {
        $mine = array_values(array_filter((array) $this->audiences));

        return $mine === [] || in_array($audience, $mine, true);
    }

    /** The phase a group tests in. */
    public static function phaseOf(string $group): string
    {
        return match ($group) {
            self::NON_TECHNICAL => QaRun::PHASE_UX,
            self::OVERSEER => QaRun::PHASE_OVERSEER,
            default => QaRun::PHASE_DEV,
        };
    }

    public function phase(): string
    {
        return self::phaseOf((string) $this->group);
    }
}
