<?php

namespace Shirahcan\QaKit\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Shirahcan\QaKit\Documents\DefaultTemplates;
use Shirahcan\QaKit\Documents\DocumentCategories;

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

    protected $fillable = ['kind', 'title', 'description', 'fields', 'has_mrz', 'has_photo', 'active', 'updated_by',
        'body', 'aliases', 'audience', 'issuer', 'category'];

    protected $casts = ['fields' => 'array', 'aliases' => 'array', 'has_mrz' => 'boolean', 'has_photo' => 'boolean', 'active' => 'boolean'];

    /**
     * Every default template: qa-kit's own, then each product's (v0.53.0). A product lists provider classes in
     * `qa-kit.document_templates`, each with a static `all()` returning rows in DefaultTemplates' shape. A product row
     * for a kind qa-kit already has is laid over it key by key, so a product may add only `aliases` to `passport`.
     *
     * @return list<array<string, mixed>>
     */
    public static function defaults(): array
    {
        $rows = [];
        foreach (DefaultTemplates::all() as $t) {
            $rows[$t['kind']] = $t;
        }
        foreach ((array) config('qa-kit.document_templates', []) as $provider) {
            if (is_string($provider) && class_exists($provider) && method_exists($provider, 'all')) {
                foreach ($provider::all() as $t) {
                    $rows[$t['kind']] = array_merge($rows[$t['kind']] ?? [], $t);
                }
            }
        }

        return array_values($rows);
    }

    /**
     * Adds a default only for a kind that is missing, never over an admin's edit. A row made before v0.53.0 gains the
     * new columns it lacks (body, aliases, audience, issuer) and nothing else.
     *
     * @return int how many default kinds were added
     */
    public static function ensureDefaults(): int
    {
        $added = 0;
        foreach (self::defaults() as $t) {
            // Its group within its audience (v0.61.0): a provider row may name one, else qa-kit's default table.
            $t['category'] ??= DocumentCategories::forKind((string) $t['kind']);
            $row = self::query()->where('kind', $t['kind'])->first();
            if ($row === null) {
                self::query()->create($t);
                $added++;

                continue;
            }
            $missing = array_filter(array_intersect_key($t, array_flip(['body', 'aliases', 'audience', 'issuer', 'category'])),
                fn ($v, $k) => $v !== null && $row->getAttribute($k) === null, ARRAY_FILTER_USE_BOTH);
            if ($missing !== []) {
                $row->forceFill($missing)->save();
            }
        }

        return $added;
    }

    /**
     * The active template a slot title means: its kind written out ("bank statement"), or the longest alias the title
     * contains ("Spouse's Passport - Data Page" is a passport). Null when nothing matches: the caller makes a plain specimen.
     */
    public static function forTitle(string $title): ?self
    {
        $t = self::norm($title);
        if ($t === '') {
            return null;
        }
        $best = null;
        $bestLength = 0;
        foreach (self::query()->where('active', true)->get() as $template) {
            foreach ([str_replace('_', ' ', $template->kind), ...array_map('strval', (array) $template->aliases)] as $alias) {
                $a = self::norm($alias);
                // Whole words only: "pte" (a language test) must not match inside "accepted".
                // A plural title still matches ("Bank Statements").
                if ($a !== '' && strlen($a) > $bestLength && preg_match('/(^| )'.preg_quote($a, '/').'s?( |$)/', $t)) {
                    $best = $template;
                    $bestLength = strlen($a);
                }
            }
        }

        return $best;
    }

    private static function norm(string $s): string
    {
        return trim((string) preg_replace('/[^a-z0-9&]+/', ' ', mb_strtolower($s)));
    }

    public static function forKind(string $kind): ?self
    {
        return self::query()->where('kind', $kind)->where('active', true)->first();
    }
}
