<?php

namespace Shirahcan\QaKit\Tests;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Shirahcan\QaKit\Validations\ValidationDefinition;

/** A walk written to verify one change, run by its author (Portify plan validation-walks-2026-12-11, phase 01). */
class ValidationDefinitionTest extends TestCase
{
    /** @return array<string, mixed> */
    private function raw(array $change = []): array
    {
        return array_replace([
            'key' => 'filed-outside-card-on-prepare',
            'feature' => 'casework.submission',
            'title' => 'A consultant declares a filing made outside Portify from Prepare & download',
            'audience' => 'consultant',
            'built_by' => '3f6f1f594b',
            'kind' => 'feature',
            'checks' => ['casework.submission#a-consultant-records-a-filing-made-outside-portify'],
        ], $change);
    }

    public function test_a_valid_file_reads_with_a_stable_key(): void
    {
        $v = ValidationDefinition::fromArray($this->raw(), 'validations/casework.submission/x.yaml');

        $this->assertSame('validation:casework.submission#filed-outside-card-on-prepare', $v->unitKey());
        $this->assertSame('3f6f1f594b', $v->builtBy);
        $this->assertSame(['behaviour:casework.submission#a-consultant-records-a-filing-made-outside-portify'], $v->checks);
        $this->assertNull($v->why);
        $this->assertSame('feature', $v->kind);
    }

    public function test_checks_are_optional(): void
    {
        $raw = $this->raw();
        unset($raw['checks']);

        $this->assertSame([], ValidationDefinition::fromArray($raw, 'f.yaml')->checks);
    }

    public function test_a_feature_named_with_dashes_is_accepted(): void
    {
        $v = ValidationDefinition::fromArray($this->raw(['feature' => 'cases.client-view.list']), 'f.yaml');

        $this->assertSame('validation:cases.client-view.list#filed-outside-card-on-prepare', $v->unitKey());
    }

    /** @return array<string, array{0: array<string, mixed>, 1: string}> */
    public static function refusals(): array
    {
        return [
            'bad key' => [['key' => 'Has Spaces'], 'key must be'],
            'no feature' => [['feature' => ''], 'feature must be'],
            'feature with a stray dash' => [['feature' => 'cases.-list'], 'feature must be'],
            'feature with spaces' => [['feature' => 'cases client view'], 'feature must be'],
            'no title' => [['title' => ' '], 'title is required'],
            'unknown audience' => [['audience' => 'robot'], 'audience must be'],
            'no built_by' => [['built_by' => ''], 'built_by is required'],
            'no kind' => [['kind' => ''], 'kind must say what the change was'],
            'unknown kind' => [['kind' => 'chore'], 'kind must say what the change was'],
        ];
    }

    #[DataProvider('refusals')]
    public function test_a_bad_file_is_refused_naming_the_file(array $change, string $message): void
    {
        try {
            ValidationDefinition::fromArray($this->raw($change), 'validations/x/y.yaml');
            $this->fail('expected a refusal');
        } catch (\InvalidArgumentException $e) {
            $this->assertStringStartsWith('validations/x/y.yaml: ', $e->getMessage());
            $this->assertStringContainsString($message, $e->getMessage());
        }
    }
}
