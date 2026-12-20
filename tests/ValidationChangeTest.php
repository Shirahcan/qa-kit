<?php

namespace Shirahcan\QaKit\Tests;

use PHPUnit\Framework\TestCase;
use Shirahcan\QaKit\Validations\ValidationChange;

/** The change a validation proves, named and described, so the Validations tab groups by real work (owner 2026-12-20). */
class ValidationChangeTest extends TestCase
{
    /** @return array<string, mixed> */
    private function change(array $over = []): array
    {
        return array_replace([
            'key' => 'blog-author-list',
            'kind' => 'feature',
            'title' => 'Blog author list',
            'about' => 'Admins keep the blog\'s authors in a list; each post picks one.',
            'validations' => ['growth.blog#blog-authors'],
        ], $over);
    }

    public function test_a_change_indexes_its_validations_and_leads_with_its_verb(): void
    {
        $index = ValidationChange::index([$this->change(), $this->change(['key' => 'card-pictures', 'kind' => 'fix',
            'title' => 'Card pictures', 'validations' => ['growth.blog#blog-listing']])], 'changes.yaml');

        $this->assertSame('blog-author-list', $index['growth.blog#blog-authors']->key);
        $this->assertSame('Added', $index['growth.blog#blog-authors']->verb());
        $this->assertSame(['key' => 'card-pictures', 'kind' => 'fix', 'verb' => 'Fixed', 'title' => 'Card pictures',
            'about' => 'Admins keep the blog\'s authors in a list; each post picks one.'], $index['growth.blog#blog-listing']->toArray());
    }

    /** @return array<string, array{0: array<string, mixed>, 1: string}> */
    public static function badChanges(): array
    {
        return [
            'no about' => [['about' => ' '], 'about is required'],
            'unknown kind' => [['kind' => 'misc'], 'kind must say'],
            'no validations' => [['validations' => []], 'validations is required'],
            'a validation not named feature#key' => [['validations' => ['blog-authors']], 'must be <feature>#<key>'],
            'a bad key' => [['key' => 'Blog Authors'], 'key must be lower-case'],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('badChanges')]
    public function test_a_change_missing_what_a_reader_needs_is_refused_naming_it(array $over, string $message): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage($message);
        ValidationChange::index([$this->change($over)], 'changes.yaml');
    }

    public function test_a_validation_in_two_changes_is_refused(): void
    {
        $this->expectExceptionMessage('growth.blog#blog-authors is in both blog-author-list and other');
        ValidationChange::index([$this->change(), $this->change(['key' => 'other'])], 'changes.yaml');
    }

    public function test_the_same_change_twice_is_refused(): void
    {
        $this->expectExceptionMessage('change blog-author-list is listed twice');
        ValidationChange::index([$this->change(), $this->change(['validations' => ['growth.blog#other']])], 'changes.yaml');
    }

    public function test_a_file_that_is_not_a_list_is_refused(): void
    {
        $this->expectExceptionMessage('must be a list of changes');
        ValidationChange::index(['blog' => $this->change()], 'changes.yaml');
    }
}
