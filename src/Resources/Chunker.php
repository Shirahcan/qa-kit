<?php

namespace Shirahcan\QaKit\Resources;

/**
 * Splits a resource into chunks that each fit `$maxTokens`, deterministically (owner 2026-12-05: pages and code are read
 * IN FULL, in chunks). The same resource and size always give the same chunks, so a handle always has the same N.
 *
 * - Whole lines only: code by its lines, a page by its rendered items. A line bigger than half a chunk (a minified line,
 *   a long paragraph) is the only thing ever split, into marked parts (`12.1`, `12.2`), never dropped.
 * - Natural boundaries: on a page, a section that would not fit in what is left starts the next chunk, once the chunk
 *   holds at least half its room.
 * - Overlap: the next chunk repeats the last 20 code lines, or the section heading it continues, so meaning carries
 *   across the boundary. The overlap is counted inside the budget.
 */
class Chunker
{
    public const CODE_OVERLAP = 20;

    public function __construct(private TokenCounter $counter = new TokenCounter) {}

    /** @return list<Chunk> */
    public function chunks(QaResource $resource, int $maxTokens): array
    {
        $maxTokens = max(200, $maxTokens);
        $rows = $this->rows($resource, intdiv($maxTokens, 2));
        $n = count($rows);
        $isPage = array_filter($rows, fn ($r) => $r['header']) !== []; // a structured capture; code and text chunk by lines
        $groups = [];
        $i = 0;
        while ($i < $n) {
            $lines = [];
            $used = 0;
            $overlap = $groups === [] ? [] : $this->overlap($rows, $i, $isPage, intdiv($maxTokens, 4));
            foreach ($overlap as $o) {
                $lines[] = $o;
                $used += $o['tokens'];
            }
            $start = $i;
            while ($i < $n) {
                $row = $rows[$i];
                if ($used + $row['tokens'] > $maxTokens) {
                    break;
                }
                if ($isPage && $i > $start && $row['header'] && $used >= intdiv($maxTokens, 2)
                    && $used + $this->sectionTokens($rows, $i) > $maxTokens) {
                    break;
                }
                $lines[] = $row;
                $used += $row['tokens'];
                $i++;
            }
            if ($i === $start) { // cannot happen once lines are split to half a chunk, but never loop forever
                $lines[] = $rows[$i];
                $used += $rows[$i]['tokens'];
                $i++;
            }
            $groups[] = ['lines' => $lines, 'from' => $rows[$start]['line'], 'to' => $rows[$i - 1]['line'], 'tokens' => $used];
        }
        $of = count($groups);
        $out = [];
        foreach ($groups as $k => $g) {
            $sections = array_values(array_unique(array_filter(array_map(fn ($l) => $l['section'], $g['lines']))));
            $out[] = new Chunk($resource->handle(), $k + 1, $of, $g['from'], $g['to'], $sections,
                implode("\n", array_map(fn ($l) => $l['label'].': '.$l['text'], $g['lines'])), $g['tokens']);
        }

        return $out;
    }

    /** @return list<array{line: int, label: string, section: ?string, text: string, header: bool, tokens: int}> */
    private function rows(QaResource $resource, int $maxLine): array
    {
        $rows = [];
        foreach ($resource->lines() as $l) {
            $tokens = $this->counter->count($l['line'].': '.$l['text']) + 1;
            $header = $l['section'] !== null && str_starts_with($l['text'], '## ');
            if ($tokens <= $maxLine) {
                $rows[] = ['line' => $l['line'], 'label' => (string) $l['line'], 'section' => $l['section'], 'text' => $l['text'], 'header' => $header, 'tokens' => $tokens];

                continue;
            }
            $size = max(1, $maxLine * 3 - 20);
            $parts = mb_str_split($l['text'], $size);
            foreach ($parts as $p => $part) {
                $rows[] = ['line' => $l['line'], 'label' => $l['line'].'.'.($p + 1), 'section' => $l['section'], 'text' => $part, 'header' => false,
                    'tokens' => $this->counter->count($l['line'].'.'.($p + 1).': '.$part) + 1];
            }
        }

        return $rows;
    }

    /** What the next chunk repeats from before `$i`, within `$room` tokens. @return list<array<string, mixed>> */
    private function overlap(array $rows, int $i, bool $isPage, int $room): array
    {
        if ($isPage) {
            if ($rows[$i]['header']) {
                return [];
            }
            for ($j = $i - 1; $j >= 0; $j--) {
                if ($rows[$j]['header'] && $rows[$j]['section'] === $rows[$i]['section']) {
                    return $rows[$j]['tokens'] <= $room ? [['text' => $rows[$j]['text'].' (continued)'] + $rows[$j]] : [];
                }
            }

            return [];
        }
        $out = [];
        $used = 0;
        for ($j = $i - 1; $j >= 0 && count($out) < self::CODE_OVERLAP; $j--) {
            if ($used + $rows[$j]['tokens'] > $room) {
                break;
            }
            array_unshift($out, $rows[$j]);
            $used += $rows[$j]['tokens'];
        }

        return $out;
    }

    /** Tokens from the header at `$i` to the end of its section. */
    private function sectionTokens(array $rows, int $i): int
    {
        $sum = $rows[$i]['tokens'];
        for ($j = $i + 1; $j < count($rows) && ! $rows[$j]['header']; $j++) {
            $sum += $rows[$j]['tokens'];
        }

        return $sum;
    }
}
