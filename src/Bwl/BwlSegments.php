<?php

namespace Shirahcan\QaKit\Bwl;

/**
 * A walk cut at each `goto`, so it is written, checked and audited a page at a time (owner 2026-12-04, page by page).
 *
 * Every line from a goto up to the next goto belongs to that page. A `# page #<number>` comment on the line right before
 * a goto PINS it: the page record (a numbered step of the session that wrote the walk) its lines were written from.
 * Lines that do not run on a page, wherever they sit (`server`, `as`, `expect email` / `record` / `request`, and every
 * line before the first goto), are gathered into ONE off-page segment, keeping their line numbers.
 */
final class BwlSegments
{
    /**
     * Read off the language's own engines (Bwl::verbs / Bwl::expectations): a `tab` step runs on the page. Besides
     * those, a `say` caption belongs to the page it explains, and `says` (negated or not) / `request` read what that
     * page showed or sent.
     */
    private const ALSO_ON_THE_PAGE = ['say', 'says', 'request', 'while', 'highlight'];

    /**
     * @return list<array{page: bool, path: ?string, pin: ?int, pins: list<int>, as: ?string, lines: list<int>, steps: list<BwlStep>, at?: int}>
     *   (`at`: a page segment's goto line; its `lines` may start earlier, with an opening caption)
     *   page segments in walk order, then the off-page segment (when it has lines)
     */
    public static function of(string $script): array
    {
        $raw = explode("\n", str_replace("\r\n", "\n", $script));
        $parsed = (new BwlParser)->parse($script);
        $pages = [];
        $off = ['page' => false, 'path' => null, 'pin' => null, 'as' => null, 'lines' => [], 'steps' => []];
        $current = null;
        $as = null;
        // Page lines before the first goto (an opening caption: `say "A visitor opens the employer page"`) describe the
        // page the walk is about to open, so they join the first page's segment, where that page's reads are the evidence
        // (0.32.1, Portify 2026-12-05: judged off the page, an opening caption could never be backed).
        $ahead = [];
        foreach ($parsed->steps as $step) {
            if ($step->verb === 'as') {
                $as = (string) ($step->args['person'] ?? '');
            }
            if ($step->verb === 'goto') {
                if ($current !== null) {
                    $pages[] = $current;
                }
                $first = $current === null && $pages === [];
                $current = ['page' => true, 'path' => (string) ($step->args['path'] ?? ''), 'pin' => self::pinBefore($raw, $step->line), 'as' => $as,
                    'lines' => [$step->line], 'steps' => [$step], 'at' => $step->line];
                if ($first && $ahead !== []) {
                    $current['lines'] = [...array_map(fn (BwlStep $a) => $a->line, $ahead), $step->line];
                    $current['steps'] = [...$ahead, $step];
                    $ahead = [];
                }

                continue;
            }
            if ($current !== null && self::onPage($step)) {
                $current['lines'][] = $step->line;
                $current['steps'][] = $step;

                continue;
            }
            if ($current === null && $pages === [] && self::onPage($step)) {
                $ahead[] = $step;

                continue;
            }
            $off['lines'][] = $step->line;
            $off['steps'][] = $step;
        }
        if ($current !== null) {
            $pages[] = $current;
        }
        // No goto at all: the held lines stay off the page, where they were.
        foreach ($ahead as $step) {
            $off['lines'][] = $step->line;
            $off['steps'][] = $step;
        }
        sort($off['lines']);
        usort($off['steps'], fn (BwlStep $a, BwlStep $b) => $a->line <=> $b->line);
        // A page that changes screen without a new goto (the journey: a question, then the agreement) is re-pinned by a
        // `# page #<n>` comment between its lines: `pins` lists every record the segment's lines were written from.
        $comments = [];
        foreach ($raw as $i => $text) {
            if (preg_match('/^\s*#\s*page\s*#?\s*(\d+)\s*$/i', $text, $m) === 1) {
                $comments[$i + 1] = (int) $m[1];
            }
        }
        foreach ($pages as $k => $seg) {
            $from = $seg['at'];
            $to = isset($pages[$k + 1]) ? $pages[$k + 1]['at'] : PHP_INT_MAX;
            $pins = $seg['pin'] !== null ? [$seg['pin']] : [];
            foreach ($comments as $line => $seq) {
                if ($line > $from && $line < $to && ! self::isPinOf($raw, $line, $to)) {
                    $pins[] = $seq;
                }
            }
            $pages[$k]['pins'] = array_values(array_unique($pins));
        }
        $off['pins'] = [];

        return $off['lines'] === [] ? $pages : [...$pages, $off];
    }

    /** Whether a step runs on (or reads) the page in front of the person. */
    public static function onPage(BwlStep $step): bool
    {
        $name = $step->verb === 'expect' ? (string) ($step->args['what'] ?? '') : $step->verb;

        return $step->engine() === 'tab' || in_array($name, self::ALSO_ON_THE_PAGE, true);
    }

    /**
     * The label a page step names, when it names one: `click button "X"` gives X, `expect text "X"` gives X.
     */
    public static function label(BwlStep $step): ?string
    {
        $target = $step->args['target'] ?? null;
        if (is_array($target) && isset($target[1]) && is_string($target[1])) {
            return $target[1];
        }
        if ($step->verb === 'expect' && in_array($step->args['what'] ?? '', ['text', 'visible'], true) && is_string($step->args['words'] ?? null)) {
            return $step->args['words'];
        }

        return null;
    }

    /** Whether the comment on `$line` is the pin of the goto on `$gotoLine` (only blank lines between them). */
    private static function isPinOf(array $raw, int $line, int $gotoLine): bool
    {
        if ($gotoLine === PHP_INT_MAX) {
            return false;
        }
        for ($i = $line; $i < $gotoLine - 1; $i++) {
            if (trim($raw[$i] ?? '') !== '') {
                return false;
            }
        }

        return true;
    }

    /** The `# page #<n>` pin on the nearest non-blank line above `$line` (1-based), or null. */
    private static function pinBefore(array $raw, int $line): ?int
    {
        for ($i = $line - 2; $i >= 0; $i--) {
            $text = trim($raw[$i] ?? '');
            if ($text === '') {
                continue;
            }

            return preg_match('/^#\s*page\s*#?\s*(\d+)\s*$/i', $text, $m) === 1 ? (int) $m[1] : null;
        }

        return null;
    }
}
