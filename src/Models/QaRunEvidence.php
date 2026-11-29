<?php

namespace Shirahcan\QaKit\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** What a run actually did: a request, a page state, an email, an error or a document, mapped to the unit it exercised. */
class QaRunEvidence extends Model
{
    use HasUuids;

    public const UPDATED_AT = null;

    public const KINDS = ['request', 'page_state', 'email', 'error', 'document'];

    protected $table = 'qa_run_evidence';

    protected $fillable = ['run_id', 'kind', 'unit_key', 'source_id', 'payload', 'created_at'];

    protected $casts = ['payload' => 'array'];
}
