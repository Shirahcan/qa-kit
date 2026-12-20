<?php

namespace Shirahcan\QaKit\Bwl;

/**
 * Presets (v0.73.0, Portify plan walk-bootstrap-2026-12-18 phase 11): a start-up configuration written ONCE and reused,
 * so a flow change is fixed in one place instead of in every walk that copied the same ten setup lines.
 *
 *     server setup cases/marketplace-paid-checklist client=pia case=visa
 *
 * A preset is BWL text the product keeps (Portify: `docs/qa/setups/<area>/<name>.bwl`). Its header declares its
 * parameters, each with a default or none (then the walk must give it):
 *
 *     # setup: A marketplace case, paid, its checklist started
 *     # param: client=client
 *     # param: package="visitor visa"
 *     server make user first_name="Pia" last_name="Setup{run}" as=<<client>>
 *
 * `<<name>>` is replaced by the parameter's value before the line is read; `{name}` stays a walk name as everywhere.
 * BwlParser expands the step in place, so every reader (the runner, an audit, a guard, a staleness check) sees the
 * same steps, each carrying the line of the `server setup` that made it. A preset may use another (at most 3 deep);
 * one that uses itself is refused.
 */
final class BwlSetups
{
    /** How deep presets may nest. */
    public const DEPTH = 3;

    /** @var (\Closure(string): ?string)|null name => the preset's text, or null when there is none */
    private static ?\Closure $store = null;

    /** The product names where presets come from. Null clears it (then every `server setup` is refused, in words). */
    public static function from(?\Closure $store): void
    {
        self::$store = $store;
    }

    /** The preset's text, or null. Names are area/name in lowercase words, never a path. */
    public static function text(string $name): ?string
    {
        if (self::$store === null || preg_match('#^[a-z0-9][a-z0-9_-]*(/[a-z0-9][a-z0-9_-]*)?$#', $name) !== 1) {
            return null;
        }
        $text = (self::$store)($name);

        return is_string($text) && trim($text) !== '' ? $text : null;
    }

    /**
     * The preset's parameters and their defaults (null = none, the walk must give it): its `# param:` header lines.
     *
     * @return array<string, ?string>
     */
    public static function params(string $text): array
    {
        $out = [];
        foreach (preg_split('/\R/', $text) ?: [] as $line) {
            $line = trim($line);
            if ($line === '') {
                continue;
            }
            if (! str_starts_with($line, '#')) {
                break;
            }
            if (preg_match('/^#\s*param:\s*([a-z][a-z0-9_]*)\s*(?:=\s*(.*))?$/', $line, $m) === 1) {
                $default = isset($m[2]) ? trim($m[2]) : null;
                if ($default !== null && strlen($default) >= 2 && $default[0] === '"' && str_ends_with($default, '"')) {
                    $default = stripcslashes(substr($default, 1, -1));
                }
                $out[$m[1]] = $default;
            }
        }

        return $out;
    }

    /** What the preset says it sets up: its `# setup:` header line, or ''. */
    public static function title(string $text): string
    {
        return preg_match('/^\s*#\s*setup:\s*(.+)$/m', $text, $m) === 1 ? trim($m[1]) : '';
    }

    /**
     * The preset's step lines with every `<<param>>` filled, comments and blanks dropped.
     *
     * @param  array<string, string>  $given  what the walk gave
     * @return list<string>
     */
    public static function lines(string $name, string $text, array $given): array
    {
        $params = self::params($text);
        foreach (array_keys($given) as $key) {
            if (! array_key_exists($key, $params)) {
                throw new \InvalidArgumentException("The preset {$name} has no parameter {$key}. It takes: ".self::describe($params).'.');
            }
        }
        $values = [];
        foreach ($params as $key => $default) {
            $value = $given[$key] ?? $default;
            if ($value === null) {
                throw new \InvalidArgumentException("The preset {$name} needs {$key}=... (it takes: ".self::describe($params).').');
            }
            $values['<<'.$key.'>>'] = $value;
        }
        $out = [];
        foreach (preg_split('/\R/', $text) ?: [] as $line) {
            $line = trim($line);
            if ($line === '' || str_starts_with($line, '#')) {
                continue;
            }
            $filled = strtr($line, $values);
            if (preg_match('/<<([a-z][a-z0-9_]*)>>/', $filled, $m) === 1) {
                throw new \InvalidArgumentException("The preset {$name} uses <<{$m[1]}>> but declares no \"# param: {$m[1]}\".");
            }
            $out[] = $filled;
        }

        return $out;
    }

    /** @param  array<string, ?string>  $params */
    private static function describe(array $params): string
    {
        if ($params === []) {
            return 'no parameters';
        }

        return implode(', ', array_map(fn ($k, $d) => $d === null ? $k : "{$k} (default {$d})", array_keys($params), $params));
    }
}
