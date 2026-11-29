<?php

namespace Shirahcan\QaKit\Models;

use Illuminate\Database\Eloquent\Model;

/** An atomic unit's last passing run, at which commit, and whether the code has changed since (stale). */
class QaCoverage extends Model
{
    protected $table = 'qa_coverage';

    protected $primaryKey = 'unit_key';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = ['unit_key', 'last_passed_run_id', 'commit', 'stale'];

    protected $casts = ['stale' => 'boolean'];
}
