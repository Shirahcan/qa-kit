<?php

namespace Shirahcan\QaKit\Models;

use Illuminate\Database\Eloquent\Model;

/** What one step of a walk did: passed, failed, not_checked (needs the tab, on the server) or skipped, with evidence. */
class QaWalkStep extends Model
{
    public const PASSED = 'passed';

    public const FAILED = 'failed';

    public const NOT_CHECKED = 'not_checked';

    public const SKIPPED = 'skipped';

    public const STATUSES = [self::PASSED, self::FAILED, self::NOT_CHECKED, self::SKIPPED];

    public $timestamps = false;

    protected $table = 'qa_walk_steps';

    protected $fillable = ['walk_id', 'idx', 'line', 'verb', 'status', 'evidence', 'error', 'at'];

    protected $casts = ['evidence' => 'array', 'at' => 'datetime', 'idx' => 'integer', 'line' => 'integer'];
}
