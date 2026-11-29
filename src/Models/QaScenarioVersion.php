<?php

namespace Shirahcan\QaKit\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;

/** One immutable version of a scenario: its steps, its checks, and the units it covers. */
class QaScenarioVersion extends Model
{
    use HasUuids;

    public const UPDATED_AT = null;

    protected $table = 'qa_scenario_versions';

    protected $fillable = ['scenario_id', 'version', 'steps', 'checks', 'author_user_id', 'change_note', 'created_at'];

    protected $casts = ['steps' => 'array', 'checks' => 'array', 'version' => 'integer'];

    public function scenario(): BelongsTo
    {
        return $this->belongsTo(QaScenario::class, 'scenario_id');
    }

    /** @return list<string> */
    public function unitKeys(): array
    {
        return DB::table('qa_scenario_units')->where('scenario_version_id', $this->getKey())->orderBy('unit_key')->pluck('unit_key')->all();
    }

    /** @param  list<string>  $unitKeys */
    public function linkUnits(array $unitKeys): void
    {
        $rows = array_map(fn ($k) => ['scenario_version_id' => $this->getKey(), 'unit_key' => $k], array_values(array_unique($unitKeys)));
        foreach (array_chunk($rows, 500) as $chunk) {
            DB::table('qa_scenario_units')->insertOrIgnore($chunk);
        }
    }
}
