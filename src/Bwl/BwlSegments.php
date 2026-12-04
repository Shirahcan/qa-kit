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
     * those, a `say` caption belongs to the page it explains, and `says` / `no_says` / `request` read what that page
     * showed or sent.
     */
    private const ALSO_ON_THE_PAGE = ['say', 'says', 'no_says', 'request'];

    /**
     * @return list<array{page: bool, path: ?string, pin: ?int, as: ?string, lines: list<int>, steps: list<BwlStep>}>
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
        foreach ($parsed->steps as $step) {
            if ($step->verb === 'as') {
                $as = (string) ($step->args['person'] ?? '');
            }
            if ($step->verb === 'goto') {
                if ($current !== null) {
                    $pages[] = $current;
                }
                $current = ['page' => true, 'path' => (string) ($step->args['path'] ?? ''), 'pin' => self::pinBefore($raw, $step->line), 'as' => $as,
                    'lines' => [$step->line], 'steps' => [$step]];

                continue;
            }
            if ($current !== null && self::onPage($step)) {
                $current['lines'][] = $step->line;
                $current['steps'][] = $step;

                continue;
            }
            $off['lines'][] = $step->line;
            $off['steps'][] = $step;
        }
        if ($current !== null) {
            $pages[] = $current;
        }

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
