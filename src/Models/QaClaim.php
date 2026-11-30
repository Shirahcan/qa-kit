<?php

namespace Shirahcan\QaKit\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** A tester holding a unit (or feature) so nobody else tests it at the same time. It lapses at `expires_at`. */
class QaClaim extends Model
{
    use HasUuids;

    protected $table = 'qa_claims';

    protected $fillable = ['unit_key', 'tester_user_id', 'phase', 'claimed_at', 'expires_at', 'released_at'];

    protected $casts = ['claimed_at' => 'datetime', 'expires_at' => 'datetime', 'released_at' => 'datetime'];

    public function scopeActive(Builder $q): Builder
    {
        return $q->whereNull('released_at')->where('expires_at', '>', now());
    }
}
