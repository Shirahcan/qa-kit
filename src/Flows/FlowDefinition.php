<?php

namespace Shirahcan\QaKit\Flows;

/**
 * A tester-facing flow (Portify plan flow-tester-passes-2026-12-09, phase 01a): a short story (a `mini`) or a long one
 * (a `journey`) told in scenes, each scene naming the unit checks it re-proves. A non-technical tester runs the whole
 * story; the flow opens to them when every check it proves has a current pass. The product reads its YAML files and
 * hands each one here as an array; this class owns what a flow must be, so every product validates it the same way.
 */
final class FlowDefinition
{
    public const KINDS = ['mini', 'journey'];

    public const AUDIENCES = ['client', 'consultant', 'employer', 'admin', 'partner', 'guest', 'cross'];

    public const STATUSES = ['active', 'paused'];

    /** A mini is a short spell for a tester (owner 2026-12-09: 5-10 minutes); a little slack, never a journey. */
    public const MINI_MAX_MINUTES = 15;

    /**
     * @param  list<array{id: string, title: string, as: string, where: ?string, do: list<string>, see: list<string>, ux: list<string>, proves: list<string>, prelude: ?string}>  $scenes
     * @param  list<string>  $composes
     * @param  array{name?: string, who?: string}  $persona
     */
    private function __construct(
        public readonly string $key,
        public readonly string $kind,
        public readonly string $audience,
        public readonly string $status,
        public readonly ?string $pausedNote,
        public readonly string $title,
        public readonly string $story,
        public readonly array $persona,
        public readonly int $minutes,
        public readonly array $composes,
        public readonly array $scenes,
        public readonly string $file,
    ) {}

    /** @param  array<string, mixed>  $raw */
    public static function fromArray(array $raw, string $file): self
    {
        $fail = fn (string $why) => throw new \InvalidArgumentException("{$file}: {$why}");

        $key = trim((string) ($raw['key'] ?? ''));
        if (! preg_match('/^[a-z]+\.[a-z0-9]+(-[a-z0-9]+)*$/', $key)) {
            $fail('key must be <audience>.<words-with-dashes>, e.g. client.upload-your-passport');
        }
        $kind = (string) ($raw['kind'] ?? '');
        if (! in_array($kind, self::KINDS, true)) {
            $fail('kind must be one of '.implode(', ', self::KINDS));
        }
        $audience = (string) ($raw['audience'] ?? '');
        if (! in_array($audience, self::AUDIENCES, true)) {
            $fail('audience must be one of '.implode(', ', self::AUDIENCES));
        }
        $status = (string) ($raw['status'] ?? 'active');
        if (! in_array($status, self::STATUSES, true)) {
            $fail('status must be active or paused');
        }
        $pausedNote = isset($raw['paused_note']) ? trim((string) $raw['paused_note']) : null;
        if ($status === 'paused' && ($pausedNote === null || $pausedNote === '')) {
            $fail('a paused flow says why in paused_note');
        }
        $title = trim((string) ($raw['title'] ?? ''));
        $story = trim((string) ($raw['story'] ?? ''));
        if ($title === '' || $story === '') {
            $fail('title and story are both required');
        }
        $minutes = (int) ($raw['minutes'] ?? 0);
        if ($minutes < 1 || ($kind === 'mini' && $minutes > self::MINI_MAX_MINUTES)) {
            $fail('minutes must be 1 or more, and at most '.self::MINI_MAX_MINUTES.' for a mini');
        }
        $composes = array_values(array_map('strval', (array) ($raw['composes'] ?? [])));
        if ($kind === 'mini' && $composes !== []) {
            $fail('only a journey composes other flows');
        }

        $scenes = [];
        foreach ((array) ($raw['scenes'] ?? []) as $i => $s) {
            $s = (array) $s;
            $id = (string) ($s['id'] ?? '');
            if (! preg_match('/^[a-z][a-z0-9-]*$/', $id)) {
                $fail("scene id \"{$id}\" (scene ".($i + 1).') must be lower-case words with dashes');
            }
            if (in_array($id, array_column($scenes, 'id'), true)) {
                $fail("scene id \"{$id}\" is used twice");
            }
            $proves = array_values(array_unique(array_map([self::class, 'checkKey'], array_map('strval', (array) ($s['proves'] ?? [])))));
            if ($proves === []) {
                $fail("scene \"{$id}\" proves no check: name the unit checks it re-proves");
            }
            $sceneTitle = trim((string) ($s['title'] ?? ''));
            $as = trim((string) ($s['as'] ?? ''));
            if ($sceneTitle === '' || $as === '') {
                $fail("scene \"{$id}\" needs a title and the person it is for (as)");
            }
            $scenes[] = [
                'id' => $id,
                'title' => $sceneTitle,
                'as' => $as,
                'where' => isset($s['where']) ? (string) $s['where'] : null,
                'do' => array_values(array_map('strval', (array) ($s['do'] ?? []))),
                'see' => array_values(array_map('strval', (array) ($s['see'] ?? []))),
                'ux' => array_values(array_map('strval', (array) ($s['ux'] ?? []))),
                'proves' => $proves,
                'prelude' => isset($s['prelude']) ? (string) $s['prelude'] : null,
                // v0.55.5: what this scene makes is removed when it ends (the walk's `scene ... reset` says the same).
                'reset' => filter_var($s['reset'] ?? false, FILTER_VALIDATE_BOOLEAN),
            ];
        }
        if ($scenes === []) {
            $fail('scenes: a flow has at least one scene');
        }

        return new self($key, $kind, $audience, $status, $pausedNote, $title, $story, (array) ($raw['persona'] ?? []),
            $minutes, $composes, $scenes, $file);
    }

    /** A check named `feature#check` or `behaviour:feature#check`, as the register keys it. */
    public static function checkKey(string $key): string
    {
        $key = trim($key);

        return str_starts_with($key, 'behaviour:') ? $key : 'behaviour:'.$key;
    }

    /** The flow's register key. */
    public function unitKey(): string
    {
        return 'flow:'.$this->key;
    }

    public function paused(): bool
    {
        return $this->status === 'paused';
    }

    /** @return list<string> every check any scene proves, once, in the order the story reaches them */
    public function dependencies(): array
    {
        return array_values(array_unique(array_merge(...array_column($this->scenes, 'proves'))));
    }
}
