<?php

namespace Shirahcan\QaKit\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** How a route or page prefix (or a whole extractor source) maps to a suite and a feature. Data, editable by an admin. */
class QaAreaRule extends Model
{
    use HasUuids;

    public const MATCH_ROUTE_PREFIX = 'route_prefix';

    public const MATCH_PAGE_PREFIX = 'page_prefix';

    public const MATCH_SOURCE = 'source';

    protected $table = 'qa_area_rules';

    protected $fillable = ['match_type', 'pattern', 'suite_key', 'suite_title', 'feature_key', 'feature_title', 'position'];

    protected $casts = ['position' => 'integer'];
}
