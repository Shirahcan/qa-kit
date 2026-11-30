<?php

namespace Shirahcan\QaKit\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Shirahcan\QaKit\Documents\DefaultTemplates;

/**
 * One kind of test document (roadmap Part C): its fields and where each value comes from. Data, so an admin changes a
 * layout without a deploy. The defaults are added only for a kind that is missing, never over an admin's edit.
 *
 * @property string $kind
 * @property string $title
 * @property array<int, array{name: string, label: string, source: string, default?: string}> $fields
 * @property bool $has_mrz
 * @property bool $has_photo
 * @property bool $active
 */
class QaDocumentTemplate extends Model
{
    use HasUuids;

    protected $table = 'qa_document_templates';

    protected $fillable = ['kind', 'title', 'description', 'fields', 'has_mrz', 'has_photo', 'active', 'updated_by'];

    protected $casts = ['fields' => 'array', 'has_mrz' => 'boolean', 'has_photo' => 'boolean', 'active' => 'boolean'];

    /** @return int how many default kinds were added */
    public static function ensureDefaults(): int
    {
        $added = 0;
        foreach (DefaultTemplates::all() as $t) {
            if (! self::query()->where('kind', $t['kind'])->exists()) {
                self::query()->create($t);
                $added++;
            }
        }

        return $added;
    }

    public static function forKind(string $kind): ?self
    {
        return self::query()->where('kind', $kind)->where('active', true)->first();
    }
}
