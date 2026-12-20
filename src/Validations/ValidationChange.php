<?php

namespace Shirahcan\QaKit\Validations;

/**
 * One piece of work the validations prove (Portify owner 2026-12-20: "grouped better - e.g. what was actually
 * fixed/added/updated/etc with proper description, instead of general groups"). The Validations tab files each
 * validation under the change it verifies, named and described in plain words, instead of under a broad kind.
 *
 * The product keeps every change in ONE file (`validations/changes.yaml`, a list) that names its validations by
 * `<feature>#<key>`, so a change's words live in one place and no validation file repeats them. This class owns what a
 * change must be and that no validation sits in two changes, so every product files them the same way.
 */
final class ValidationChange
{
    /** What the change did, as the verb a group heading leads with, in the order the tab lists them. */
    public const VERBS = [
        'fix' => 'Fixed',
        'gap' => 'Gap closed',
        'feature' => 'Added',
        'improvement' => 'Improved',
        'tooling' => 'Testing tool',
    ];

    /** @param  list<string>  $validations  `<feature>#<key>` of each validation it groups */
    private function __construct(
        public readonly string $key,
        public readonly string $kind,
        public readonly string $title,
        public readonly string $about,
        public readonly array $validations,
    ) {}

    /** @param  array<string, mixed>  $raw */
    public static function fromArray(array $raw, string $file): self
    {
        $key = trim((string) ($raw['key'] ?? ''));
        $fail = fn (string $why) => throw new \InvalidArgumentException("{$file}: ".($key !== '' ? "change {$key}: " : '').$why);
        if (! preg_match('/^[a-z0-9]+(-[a-z0-9]+)*$/', $key)) {
            $fail('key must be lower-case words with dashes, e.g. blog-author-list');
        }
        $kind = (string) ($raw['kind'] ?? '');
        if (! array_key_exists($kind, self::VERBS)) {
            $fail('kind must say what the change was: '.implode(', ', array_keys(self::VERBS)));
        }
        $title = trim((string) ($raw['title'] ?? ''));
        if ($title === '') {
            $fail('title is required: name the thing that was fixed or added, e.g. "Blog author list"');
        }
        $about = trim((string) ($raw['about'] ?? ''));
        if ($about === '') {
            $fail('about is required: say in plain words what changed and why, for someone who was not there');
        }
        $validations = array_values(array_map('strval', (array) ($raw['validations'] ?? [])));
        if ($validations === []) {
            $fail('validations is required: the <feature>#<key> of each validation that proves it');
        }
        foreach ($validations as $v) {
            if (! preg_match('/^[a-z0-9_.-]+#[a-z0-9-]+$/', $v)) {
                $fail("validations: \"{$v}\" must be <feature>#<key>");
            }
        }
        if (count(array_unique($validations)) !== count($validations)) {
            $fail('validations lists one validation twice');
        }

        return new self($key, $kind, $title, $about, $validations);
    }

    /** The verb its heading leads with: "Fixed", "Added", ... */
    public function verb(): string
    {
        return self::VERBS[$this->kind];
    }

    /** @return array{key: string, kind: string, verb: string, title: string, about: string} what a validation carries of it */
    public function toArray(): array
    {
        return ['key' => $this->key, 'kind' => $this->kind, 'verb' => $this->verb(), 'title' => $this->title, 'about' => $this->about];
    }

    /**
     * The whole file, checked: every change valid, no key twice, no validation in two changes.
     *
     * @param  mixed  $raw  the parsed file: a list of changes
     * @return array<string, self> each validation's change, by `<feature>#<key>`
     */
    public static function index(mixed $raw, string $file): array
    {
        if (! is_array($raw) || ! array_is_list($raw)) {
            throw new \InvalidArgumentException("{$file}: must be a list of changes");
        }
        $keys = [];
        $byValidation = [];
        foreach ($raw as $entry) {
            $change = self::fromArray((array) $entry, $file);
            if (isset($keys[$change->key])) {
                throw new \InvalidArgumentException("{$file}: change {$change->key} is listed twice");
            }
            $keys[$change->key] = true;
            foreach ($change->validations as $v) {
                if (isset($byValidation[$v])) {
                    throw new \InvalidArgumentException("{$file}: {$v} is in both {$byValidation[$v]->key} and {$change->key}");
                }
                $byValidation[$v] = $change;
            }
        }

        return $byValidation;
    }
}
