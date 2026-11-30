<?php

namespace Shirahcan\QaKit\Register;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Shirahcan\QaKit\Models\QaUnit;

/**
 * An admin's changes to the product map (v0.7.0): words, audiences, where a node sits, a new feature, retiring one.
 * Every change marks the field as edited, so no extract or re-seed overwrites it.
 */
class MapEditor
{
    public const ADMIN_SOURCE = 'map_admin';

    public function rename(string $key, string $title, string $editor): QaUnit
    {
        $title = trim($title);
        if ($title === '') {
            throw new RegisterRefused('A name cannot be empty.');
        }

        return $this->set($this->node($key), ['title' => mb_substr($title, 0, 300)], $editor);
    }

    public function describe(string $key, string $description, string $editor): QaUnit
    {
        $description = trim($description);
        if ($description === '') {
            throw new RegisterRefused('A description cannot be empty: a tester reads it to know what to test.');
        }

        return $this->set($this->node($key), ['description' => $description], $editor);
    }

    /** @param  list<string>  $audiences */
    public function setAudiences(string $key, array $audiences, string $editor): QaUnit
    {
        $audiences = array_values(array_unique($audiences));
        $unknown = array_diff($audiences, QaUnit::AUDIENCES);
        if ($audiences === [] || $unknown !== []) {
            throw new RegisterRefused('Name who it is for, from: '.implode(', ', QaUnit::AUDIENCES).'.');
        }

        return $this->set($this->node($key), ['audiences' => $audiences], $editor);
    }

    /** Moves a feature under another area or feature, or a unit (with its checks) under a feature. */
    public function move(string $key, string $newParentKey, string $editor): QaUnit
    {
        $node = $this->node($key);
        $parent = $this->node($newParentKey);
        if ($node->level === QaUnit::LEVEL_SUITE || $node->level === QaUnit::LEVEL_ATOMIC) {
            throw new RegisterRefused('Only a feature or a unit can be moved.');
        }
        if ($node->level === QaUnit::LEVEL_UNIT && $parent->level !== QaUnit::LEVEL_FEATURE) {
            throw new RegisterRefused('A unit goes under a feature.');
        }
        if ($node->level === QaUnit::LEVEL_FEATURE && ! in_array($parent->level, [QaUnit::LEVEL_SUITE, QaUnit::LEVEL_FEATURE], true)) {
            throw new RegisterRefused('A feature goes under an area or another feature.');
        }
        if ($node->level === QaUnit::LEVEL_FEATURE && in_array($parent->key, $node->featureKeysBelow(), true)) {
            throw new RegisterRefused('A feature cannot go inside itself.');
        }
        $suite = $parent->level === QaUnit::LEVEL_SUITE ? $parent->key : (string) $parent->suite_key;

        return DB::transaction(function () use ($node, $parent, $suite, $editor) {
            $moved = $this->set($node, ['parent_key' => $parent->key], $editor);
            if ($node->level === QaUnit::LEVEL_UNIT) {
                QaUnit::query()->where('key', $node->key)->orWhere('parent_key', $node->key)
                    ->update(['suite_key' => $suite, 'feature_key' => $parent->key]);
            } else {
                // The feature, its sub-features and everything filed under them follow it to the new area.
                $below = $node->featureKeysBelow();
                QaUnit::query()->whereIn('key', $below)->orWhereIn('feature_key', $below)->update(['suite_key' => $suite]);
            }

            return $moved->refresh();
        });
    }

    /** @param  list<string>  $audiences */
    public function add(string $parentKey, string $title, string $description, array $audiences, string $editor): QaUnit
    {
        $parent = $this->node($parentKey);
        if (! in_array($parent->level, [QaUnit::LEVEL_SUITE, QaUnit::LEVEL_FEATURE], true)) {
            throw new RegisterRefused('A new feature goes under an area or another feature.');
        }
        if (trim($title) === '' || trim($description) === '') {
            throw new RegisterRefused('A new feature needs a name and a description.');
        }
        $unknown = array_diff($audiences, QaUnit::AUDIENCES);
        if ($audiences === [] || $unknown !== []) {
            throw new RegisterRefused('Name who it is for, from: '.implode(', ', QaUnit::AUDIENCES).'.');
        }
        $key = 'feature:admin.'.Str::slug($title).'-'.Str::lower(Str::random(4));

        return QaUnit::create([
            'key' => $key, 'parent_key' => $parent->key, 'level' => QaUnit::LEVEL_FEATURE, 'kind' => QaUnit::LEVEL_FEATURE,
            'source' => self::ADMIN_SOURCE, 'title' => mb_substr(trim($title), 0, 300), 'description' => trim($description),
            'audiences' => array_values(array_unique($audiences)), 'fingerprint' => hash('sha256', $key),
            'suite_key' => $parent->level === QaUnit::LEVEL_SUITE ? $parent->key : $parent->suite_key, 'feature_key' => $key,
            'edited_fields' => QaUnit::EDITABLE, 'edited_by' => $editor, 'edited_at' => now(),
        ]);
    }

    /** Retires a feature that has nothing live under it. */
    public function retire(string $key, string $editor): QaUnit
    {
        $node = $this->node($key);
        if ($node->level !== QaUnit::LEVEL_FEATURE) {
            throw new RegisterRefused('Only a feature can be retired here; units follow the code.');
        }
        if (QaUnit::query()->live()->where('parent_key', $node->key)->exists()) {
            throw new RegisterRefused('Move what is inside it first: a feature with live units or sub-features stays.');
        }
        $edited = array_values(array_unique(array_merge((array) $node->edited_fields, ['retired'])));
        $node->forceFill(['retired_at' => now(), 'edited_fields' => $edited, 'edited_by' => $editor, 'edited_at' => now()])->save();

        return $node;
    }

    private function node(string $key): QaUnit
    {
        $node = QaUnit::query()->live()->where('key', $key)->first();
        if ($node === null) {
            throw new RegisterRefused("Nothing called {$key} is in the register.");
        }

        return $node;
    }

    /** @param  array<string, mixed>  $values */
    private function set(QaUnit $node, array $values, string $editor): QaUnit
    {
        $edited = array_values(array_unique(array_merge((array) $node->edited_fields, array_keys($values))));
        $node->forceFill($values + ['edited_fields' => $edited, 'edited_by' => $editor, 'edited_at' => now()])->save();

        return $node;
    }
}
