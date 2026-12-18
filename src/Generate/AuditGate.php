<?php

namespace Shirahcan\QaKit\Generate;

use Shirahcan\QaKit\Bwl\BwlAnalyzer;
use Shirahcan\QaKit\Bwl\BwlScript;

/**
 * The code-level audit of a generated walk (v0.17.0, Porter work sessions): what the code can prove is proved by code,
 * before any model reads the walk. Every problem names its line.
 *
 * - the analyzer is clean;
 * - every `call` route exists, the acting person's audience may call it (when both are known), and every body key is
 *   one of its fields (when the route names its fields);
 * - every `goto` page exists;
 * - every quoted `expect text | toast | visible` is on the current page (source or crawl) or on some page;
 * - every `expect email template=` exists; every `expect record` model exists with the fields it filters on;
 * - every `server make` operation exists.
 *
 * A quoted string holding a `{name}` is built from saved data and is not checked here (the auditor reads it). Neither
 * are words the walk lists on a `# dynamic text: "..."` line (v0.31.0): words built in a branch or at run time are in
 * no extracted page text, so the code-level index cannot see them, and the auditor checks them against the source the
 * line cites instead (Portify 2026-12-05: a toast chosen by a ternary was refused on every audit).
 */
final class AuditGate
{
    /** @var list<string> words the walk says are built at run time */
    private array $dynamic = [];

    /**
     * The words a walk lists on its `# dynamic text: "..."` lines.
     *
     * @return list<string>
     */
    public static function dynamicText(string $script): array
    {
        preg_match_all('/^\s*#\s*dynamic text:\s*"([^"]+)"/mi', $script, $m);

        return array_values(array_unique($m[1]));
    }

    /**
     * This walk's own named fetchers, name => kind (fetch|make), v0.37.0: a `server fetch <name>` / `server make <name>`
     * naming one of them is the walk's own read or write, not an unknown resource.
     *
     * @var array<string, string>
     */
    private array $fetchers = [];

    /**
     * @param  list<string>  $given  names the walk starts with
     * @param  array<string, string>  $fetchers  this walk's own named fetchers, name => kind (v0.37.0)
     * @return list<array{line: int, problem: string}>
     */
    public function check(BwlScript $walk, DumpReader $dumps, array $given = [], string $engine = 'tab', string $script = '', array $fetchers = []): array
    {
        $this->dynamic = self::dynamicText($script);
        $this->fetchers = $fetchers;
        $out = [];
        foreach ((new BwlAnalyzer)->analyze($walk, $given, $engine)->problems as $p) {
            if ($p->severity === 'error') {
                $out[] = ['line' => $p->line, 'problem' => $p->message];
            }
        }
        $audience = null;
        $page = null;
        foreach ($walk->steps as $step) {
            $a = $step->args;
            $problem = null;
            switch ($step->verb) {
                case 'as':
                    $person = (string) ($a['person'] ?? '');
                    $audience = str_contains($person, '@') ? $dumps->audienceOf($person) : null;
                    break;
                case 'goto':
                    $page = (string) $a['path'];
                    if (! $dumps->page($this->pattern($page))) {
                        $problem = "There is no page at {$page}.";
                    }
                    break;
                case 'call':
                    $route = $dumps->route((string) $a['method'], (string) $a['path']);
                    if ($route === null) {
                        $problem = "There is no route {$a['method']} {$a['path']}.";
                    } elseif ($audience !== null && $route['roles'] !== [] && ! in_array($audience, $route['roles'], true)) {
                        $problem = "A {$audience} cannot call {$a['method']} {$a['path']} (it is for: ".implode(', ', $route['roles']).').';
                    } elseif ($route['fields'] !== []) {
                        $unknown = array_values(array_filter(array_keys((array) ($a['body'] ?? [])), fn ($k) => ! in_array(explode('.', (string) $k)[0], array_map(fn ($f) => explode('.', $f)[0], $route['fields']), true)));
                        if ($unknown !== []) {
                            $problem = "{$a['method']} {$a['path']} takes no field ".implode(', ', $unknown).' (its fields: '.implode(', ', $route['fields']).').';
                        }
                    }
                    break;
                case 'server':
                    $problem = $this->resource($a);
                    $op = (string) ($a['params']['operation'] ?? '');
                    if ($problem === null && $a['op'] === 'make' && $op !== '' && ! $dumps->operation($op)
                        && ($this->resources()?->maker($op) === null) && ($this->fetchers[$op] ?? null) !== 'make') {
                        $problem = "There is no test-data operation \"{$op}\" (and no resource by that name).";
                    }
                    break;
                case 'expect':
                    $problem = $this->expectation($a, $page, $dumps);
                    break;
                case 'say':
                case 'highlight':
                case 'while':
                    // A demo highlights what is on the page (2026-12-03): the same words check as expect visible. So does
                    // a highlight, every pick of a highlight all, and the op a while runs alongside (v0.67.1).
                    $op = $step->verb === 'while' ? (array) ($a['op']['args'] ?? []) : $a;
                    $targets = is_array($op['target'] ?? null) ? [$op['target']] : array_values(array_filter(array_map(fn ($p) => $p['target'] ?? null, (array) ($op['targets'] ?? [])), 'is_array'));
                    foreach ($targets as $target) {
                        $problem ??= $this->expectation(['what' => 'visible', 'target' => $target], $page, $dumps);
                    }
                    break;
            }
            if ($problem !== null) {
                $out[] = ['line' => $step->line, 'problem' => $problem];
            }
        }
        usort($out, fn ($x, $y) => $x['line'] <=> $y['line']);

        return $out;
    }

    /** The product's registry of walk resources (v0.35.0), when it has bound one. */
    private function resources(): ?\Shirahcan\QaKit\Walk\WalkResourceRegistry
    {
        return function_exists('app') && app()->bound(\Shirahcan\QaKit\Walk\WalkResourceRegistry::class)
            ? app(\Shirahcan\QaKit\Walk\WalkResourceRegistry::class) : null;
    }

    /**
     * A make or fetch of a registered resource names real options (v0.35.0). An older operation name on make is
     * left to the operation check.
     *
     * @param  array<string, mixed>  $a
     */
    private function resource(array $a): ?string
    {
        $registry = $this->resources();
        if ($registry === null || ! in_array($a['op'] ?? '', ['make', 'fetch', 'advance'], true)) {
            return null;
        }
        $key = (string) ($a['params']['operation'] ?? $a['params']['resource'] ?? '');
        // v0.72.0: an advance names a registered resource that has stages, always (there is no older form of it).
        if (($a['op'] ?? '') === 'advance') {
            $problems = $registry->validate((string) ($a['params']['what'] ?? ''), 'advance', (array) $a['params']);

            return $problems === [] ? null : implode(' ', $problems);
        }
        // Walks never carry raw queries (v0.37.0): a read or write no resource gives is a named fetcher of this walk.
        if ($key === 'record') {
            return "server {$a['op']} record is a raw query, which a walk never carries: craft a named fetcher for it (craft_fetcher) and write server {$a['op']} <its name>.";
        }
        if ($key !== '' && ($this->fetchers[$key] ?? null) !== null) {
            return $this->fetchers[$key] === $a['op'] ? null
                : "\"{$key}\" is this walk's {$this->fetchers[$key]} fetcher: write server {$this->fetchers[$key]} {$key}.";
        }
        if ($key === '' || ($a['op'] === 'make' && $registry->maker($key) === null)) {
            return null;
        }
        $problems = $registry->validate($key, (string) $a['op'], (array) $a['params']);

        return $problems === [] ? null : implode(' ', $problems);
    }

    /** @param  array<string, mixed>  $a */
    private function expectation(array $a, ?string $page, DumpReader $dumps): ?string
    {
        $what = (string) ($a['what'] ?? '');
        // v0.39.0: `not text|toast|visible` checks words are ABSENT, so they need not be in the code. `not disabled` /
        // `not enabled` still name a control that is there.
        $absent = ! empty($a['negated']) && in_array($what, ['text', 'toast', 'visible'], true);
        if ($what === 'fetch') {
            $name = (string) ($a['name'] ?? '');
            $kind = $this->fetchers[$name] ?? null;

            return match (true) {
                $kind === 'fetch' => null,
                $kind !== null => "\"{$name}\" is this walk's {$kind} fetcher, not a read: expect fetch names a fetch.",
                default => "There is no fetcher named \"{$name}\" in this walk: craft it (craft_fetcher) before expecting it.",
            };
        }
        $words = $absent ? null : match ($what) {
            'text', 'toast' => (string) ($a['words'] ?? ''),
            'visible', 'disabled', 'enabled' => (string) (($a['target'] ?? [])[1] ?? ''),
            default => null,
        };
        if ($words !== null && $words !== '' && ! $this->templated($words) && ! in_array($words, $this->dynamic, true)) {
            $onPage = $page !== null ? $dumps->pageWords($this->pattern($page)) : null;
            $here = $onPage !== null && $this->contains($onPage, $words);
            if (! $here && ! $dumps->wordsAnywhere($words)) {
                return "\"{$words}\" is not on ".($page ?? 'any page')." as far as the code and the pages read show. Read the page with browse, or quote what it says.";
            }
        }
        if ($what === 'email') {
            $slug = (string) ($a['params']['template'] ?? '');
            if ($slug !== '' && $dumps->template($slug) === null) {
                return "There is no email template \"{$slug}\".";
            }
        }

        return null;
    }

    /** @param  list<string>  $haystack */
    private function contains(array $haystack, string $words): bool
    {
        $w = $this->norm($words);
        foreach ($haystack as $h) {
            if (str_contains($this->norm($h), $w)) {
                return true;
            }
        }

        return false;
    }

    private function norm(string $s): string
    {
        return mb_strtolower(trim((string) preg_replace('/\s+/u', ' ', $s)));
    }

    private function templated(string $s): bool
    {
        return preg_match(\Shirahcan\QaKit\Bwl\Bwl::READ, $s) === 1;
    }

    /** The path without its query. Matching `{case}` against a page's `{id}` (any `{...}` segment) is the reader's job. */
    private function pattern(string $path): string
    {
        return (string) preg_replace('/\?.*$/', '', $path);
    }
}
