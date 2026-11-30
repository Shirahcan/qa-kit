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

    public const GROUPS = [self::DEVELOPER, self::NON_TECHNICAL];

    protected $table = 'qa_testers';

    protected $fillable = ['user_id', 'group', 'added_by'];

    /** The phase a group tests in. */
    public static function phaseOf(string $group): string
    {
        return $group === self::NON_TECHNICAL ? QaRun::PHASE_UX : QaRun::PHASE_DEV;
    }

    public function phase(): string
    {
        return self::phaseOf((string) $this->group);
    }
}
