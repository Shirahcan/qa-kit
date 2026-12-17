<?php

namespace Shirahcan\QaKit\Bwl;

use Shirahcan\Pml\Psl\Expression;
use Shirahcan\Pml\Psl\PslException;

/**
 * BWL, the browser walk language: ONE definition (`resources/bwl/verbs.json`) that the parser, the analyzer, the spec
 * taught to the model and the browser runtime all read. Never restate a verb anywhere else.
 */
final class Bwl
{
    /** @var array<string, mixed>|null */
    private static ?array $definition = null;

    /** @return array<string, mixed> */
    public static function definition(): array
    {
        return self::$definition ??= json_decode((string) file_get_contents(dirname(__DIR__, 2).'/resources/bwl/verbs.json'), true, 512, JSON_THROW_ON_ERROR);
    }

    /** @return array<string, array<string, mixed>> */
    public static function verbs(): array
    {
        return self::definition()['verbs'];
    }

    /** @return list<string> */
    public static function roles(): array
    {
        return self::definition()['roles'];
    }

    /** @return array<string, array<string, mixed>> */
    public static function serverOps(): array
    {
        return self::definition()['server_ops'];
    }

    /** The parties a saved case carries, read as {case}.<party> (2026-12-04). */
    public const PARTIES = ['client', 'consultant', 'employer', 'sponsor'];

    /** What a silent part may hold (2026-12-04): requests as its person, and checks of what they caused. */
    public const SILENT_VERBS = ['call', 'save', 'server', 'say', 'while'];

    public const SILENT_EXPECTS = ['response', 'request', 'fetch', 'email', 'notification', 'says', 'paid', 'contained', 'knowledge'];

    /** @return array<string, array<string, mixed>> */
    public static function expectations(): array
    {
        return self::definition()['expectations'];
    }

    /**
     * A {name} a value reads. An escaped `\{name\}` is literal text, never read (Portify 2026-12-05). A dotted
     * `{name.path}` (v0.35.0) reads one field of a fetched record or list: the server saves those flat, under their
     * whole dotted key (`applicants.0.id`), so every engine fills them the same way, by key.
     */
    public const READ = '/(?<!\\\\)\{([a-z][a-z0-9_]*(?:\.[a-z0-9_]+)*)\}/';

    /** The saved name a {name} or {name.path} read depends on: the part before the first dot. */
    public static function head(string $read): string
    {
        return explode('.', $read, 2)[0];
    }

    /**
     * Fill every unescaped {name} from what the walk saved (a name nobody saved stays as written), then turn `\{`
     * and `\}` into the literal braces the person types. Engines call this once per value, at the last moment.
     *
     * @param  array<string, string>  $saved
     */
    public static function fill(string $value, array $saved): string
    {
        // Expressions first (v0.47.0): a template inside one (`${name}`) must not be read as a plain {name} first.
        $value = self::compute($value, $saved);
        $filled = (string) preg_replace_callback(self::READ, fn (array $m) => $saved[$m[1]] ?? $m[0], $value);

        return self::literal($filled);
    }

    /**
     * Every `{= expr }` in a value (v0.47.0, BWL arithmetic): `[whole, inner]` pairs, braces balanced and text in
     * quotes or backticks skipped, so `{= {a: 1}.a }` and `` {= `x}` } `` are each one expression. An escaped `\{=` is
     * literal text.
     *
     * @return list<array{0: string, 1: string}>
     *
     * @throws \InvalidArgumentException when one is not closed
     */
    public static function expressions(string $value): array
    {
        $out = [];
        $len = strlen($value);
        for ($i = 0; $i < $len - 1; $i++) {
            if ($value[$i] !== '{' || $value[$i + 1] !== '=' || ($i > 0 && $value[$i - 1] === '\\')) {
                continue;
            }
            $depth = 1;
            $quote = null;
            for ($j = $i + 2; $j < $len; $j++) {
                $c = $value[$j];
                if ($quote !== null) {
                    if ($c === '\\') {
                        $j++;
                    } elseif ($c === $quote) {
                        $quote = null;
                    }
                } elseif ($c === '"' || $c === '`') {
                    $quote = $c;
                } elseif ($c === '{') {
                    $depth++;
                } elseif ($c === '}' && --$depth === 0) {
                    break;
                }
            }
            if ($depth !== 0) {
                throw new \InvalidArgumentException('An expression "{=" is not closed with "}".');
            }
            $out[] = [substr($value, $i, $j - $i + 1), trim(substr($value, $i + 2, $j - $i - 2))];
            $i = $j;
        }

        return $out;
    }

    /**
     * Work out every `{= expr }` in a value over what the walk saved, in place, as text (`60.25`, `true`, `Ada`).
     * Today is the app's today, so a walk that moved the clock (`server clock`) computes with the moved date.
     *
     * @param  array<string, mixed>  $saved
     *
     * @throws BwlExpressionFailed in a plain sentence naming the expression
     */
    public static function compute(string $value, array $saved): string
    {
        foreach (self::expressions($value) as [$whole, $inner]) {
            $value = str_replace($whole, Expression::text(self::evaluate($whole, $inner, $saved)), $value);
        }

        return $value;
    }

    /**
     * `expect value {= expr }` (v0.47.0): whether the expression is true over what the walk saved, and what it was.
     *
     * @param  array<string, mixed>  $saved
     * @return array{holds: bool, value: string}
     *
     * @throws BwlExpressionFailed
     */
    public static function holds(string $expression, array $saved): array
    {
        $found = self::expressions($expression);
        [$whole, $inner] = $found[0] ?? [$expression, trim($expression)];
        $value = self::evaluate($whole, $inner, $saved);

        return ['holds' => Expression::truthy($value), 'value' => Expression::text($value)];
    }

    /** @param array<string, mixed> $saved */
    private static function evaluate(string $whole, string $inner, array $saved): mixed
    {
        try {
            $program = Expression::compile($inner);
        } catch (PslException $e) {
            throw new BwlExpressionFailed("{$whole} is not an expression I can work out: {$e->getMessage()}");
        }
        $plain = array_filter($saved, fn ($v) => is_scalar($v) || $v === null);
        $r = Expression::evaluate($program, $plain, \Illuminate\Support\Carbon::now()->toDateString());
        if (! $r['ok']) {
            throw new BwlExpressionFailed("{$whole} could not be worked out: {$r['message']}");
        }

        return $r['value'];
    }

    /** `\{` and `\}` as the braces they stand for. */
    public static function literal(string $value): string
    {
        return str_replace(['\{', '\}'], ['{', '}'], $value);
    }
}
