<?php

namespace Shirahcan\QaKit\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * An atomic unit's last passing run IN ONE PHASE (dev or ux), at which commit, and whether the code has changed since
 * (stale). A check passed by the developers is not passed in UI/UX testing until a non-technical tester passes it.
 */
class QaCoverage extends Model
{
    use HasUuids;

    protected $table = 'qa_coverage';

    protected $fillable = ['unit_key', 'phase', 'last_passed_run_id', 'commit', 'stale'];

    protected $casts = ['stale' => 'boolean'];
}
