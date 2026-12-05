<?php

namespace Shirahcan\QaKit\Resources;

use Illuminate\Database\Eloquent\Model;

/** One chunk of a resource served to a reader (`writer` or `judge`) in a work session: how "read in full" is known. */
class QaResourceRead extends Model
{
    public const UPDATED_AT = null;

    public const WRITER = 'writer';

    public const JUDGE = 'judge';

    protected $table = 'qa_resource_reads';

    protected $fillable = ['resource_id', 'session_id', 'reader', 'chunk', 'of', 'chunk_tokens', 'created_at'];

    protected $casts = ['chunk' => 'integer', 'of' => 'integer', 'chunk_tokens' => 'integer', 'created_at' => 'datetime'];
}
