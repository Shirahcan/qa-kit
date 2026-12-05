<?php

namespace Shirahcan\QaKit\Resources;

/**
 * Exact text search in resources, with no model (owner 2026-12-05): case-insensitive, whitespace-normalised, the whole
 * phrase. Never fuzzy: judging what is "close enough" is the reader's job, and a search that guesses hides a miss.
 */
class ResourceSearch
{
    public function __construct(private ResourceStore $store, private Chunker $chunker = new Chunker) {}

    /**
     * Every line holding the words, in one resource (`page #12`, `12`) or in every reading of a URL or path.
     *
     * @return list<array{handle: string, line: int, section: ?string, text: string, chunk: ?int}>
     */
    public function find(int|string $resourceOrLocator, string $words, ?string $audience = null, ?int $chunkTokens = null): array
    {
        $needle = self::norm($words);
        if ($needle === '') {
            return [];
        }
        $resources = $this->resources($resourceOrLocator, $audience);
        $hits = [];
        foreach ($resources as $r) {
            $chunks = $chunkTokens !== null ? $this->chunker->chunks($r, $chunkTokens) : [];
            foreach ($r->lines() as $l) {
                if (str_contains(self::norm($l['text']), $needle)) {
                    $hits[] = ['handle' => $r->handle(), 'line' => $l['line'], 'section' => $l['section'], 'text' => $l['text'],
                        'chunk' => self::chunkOf($chunks, $l['line'])];
                }
            }
        }

        return $hits;
    }

    /** Whether `$quote` occurs in the resource, on `$line` when given (a memory fact's citation check). */
    public function quoted(int|string $resource, string $quote, ?int $line = null): bool
    {
        $r = $this->store->get(ResourceStore::numberOf($resource));
        if ($r === null || self::norm($quote) === '') {
            return false;
        }
        $needle = self::norm($quote);
        $lines = $r->lines();
        if ($line !== null) {
            // A quote may run over a few lines: the cited line and the next ones, joined.
            $window = array_slice($lines, max(0, $line - 1), 8);

            return str_contains(self::norm(implode(' ', array_column($window, 'text'))), $needle);
        }

        return str_contains(self::norm(implode(' ', array_column($lines, 'text'))), $needle);
    }

    public static function norm(string $s): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', mb_strtolower(html_entity_decode($s, ENT_QUOTES | ENT_HTML5))));
    }

    /** @return iterable<QaResource> */
    private function resources(int|string $resourceOrLocator, ?string $audience): iterable
    {
        $number = ResourceStore::numberOf($resourceOrLocator);
        if ($number !== null) {
            $r = $this->store->get($number);

            return $r === null ? [] : [$r];
        }

        return $this->store->forLocator((string) $resourceOrLocator, $audience);
    }

    /** @param list<Chunk> $chunks */
    private static function chunkOf(array $chunks, int $line): ?int
    {
        foreach ($chunks as $c) {
            if ($line >= $c->fromLine && $line <= $c->toLine) {
                return $c->k;
            }
        }

        return null;
    }
}
