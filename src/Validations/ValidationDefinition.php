<?php

namespace Shirahcan\QaKit\Validations;

use Shirahcan\QaKit\Flows\FlowDefinition;

/**
 * A validation walk (Portify plan validation-walks-2026-12-11, owner 2026-12-11): a walk written to verify ONE change
 * the author just built, and RUN by that author (locally, then on the test box). It lives apart from the register: its
 * own folder, its own tab, never counted toward a suite's clearance. A durable one is promoted into the register as a
 * check's walk.
 *
 * The product reads `validations/<feature>/<key>.yaml` and hands it here as an array; this class owns what a validation
 * must be, so every product validates it the same way.
 */
final class ValidationDefinition
{
    public const AUDIENCES = FlowDefinition::AUDIENCES;

    /**
     * What the change it verifies WAS (Portify owner 2026-12-18: "grouped ... by what was worked on (fixes/gaps/
     * features/etc)"), in the order the Validations tab lists them, each with the heading it is filed under.
     */
    public const KINDS = [
        'fix' => 'Fixes',
        'gap' => 'Gaps closed',
        'feature' => 'New features',
        'improvement' => 'Improvements',
        'tooling' => 'Testing and tooling',
    ];

    /**
     * @param  list<string>  $checks  register checks this change touches (behaviour:feature#check), for promotion
     */
    private function __construct(
        public readonly string $key,
        public readonly string $feature,
        public readonly string $title,
        public readonly string $audience,
        public readonly string $builtBy,
        public readonly ?string $why,
        public readonly array $checks,
        public readonly string $file,
        public readonly string $kind,
    ) {}

    /** @param  array<string, mixed>  $raw */
    public static function fromArray(array $raw, string $file): self
    {
        $fail = fn (string $why) => throw new \InvalidArgumentException("{$file}: {$why}");

        $key = trim((string) ($raw['key'] ?? ''));
        if (! preg_match('/^[a-z0-9]+(-[a-z0-9]+)*$/', $key)) {
            $fail('key must be lower-case words with dashes, e.g. filed-outside-card-on-prepare');
        }
        $feature = trim((string) ($raw['feature'] ?? ''));
        // A register feature's segments may hold dashes ("cases.client-view.list"): the register names them so, and a
        // validation of such a feature was refused until v0.59.6.
        if (! preg_match('/^[a-z0-9_]+(-[a-z0-9_]+)*(\.[a-z0-9_]+(-[a-z0-9_]+)*)*$/', $feature)) {
            $fail('feature must be the register feature it belongs to, e.g. casework.submission');
        }
        $title = trim((string) ($raw['title'] ?? ''));
        if ($title === '') {
            $fail('title is required: say what the walk proves, in plain words');
        }
        $audience = (string) ($raw['audience'] ?? '');
        if (! in_array($audience, self::AUDIENCES, true)) {
            $fail('audience must be one of '.implode(', ', self::AUDIENCES));
        }
        $builtBy = trim((string) ($raw['built_by'] ?? ''));
        if ($builtBy === '') {
            $fail('built_by is required: the commit or plan phase this walk verifies');
        }
        // Required: a validation with no kind would sit in no group, so the file is refused instead of filed nowhere.
        $kind = (string) ($raw['kind'] ?? '');
        if (! array_key_exists($kind, self::KINDS)) {
            $fail('kind must say what the change was: '.implode(', ', array_keys(self::KINDS)));
        }
        $why = isset($raw['why']) ? trim((string) $raw['why']) : null;
        $checks = array_values(array_unique(array_map([FlowDefinition::class, 'checkKey'],
            array_map('strval', (array) ($raw['checks'] ?? [])))));

        return new self($key, $feature, $title, $audience, $builtBy, $why === '' ? null : $why, $checks, $file, $kind);
    }

    /** The validation's register key: beside the tree, never inside it. */
    public function unitKey(): string
    {
        return 'validation:'.$this->feature.'#'.$this->key;
    }
}
