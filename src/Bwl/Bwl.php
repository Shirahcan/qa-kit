<?php

namespace Shirahcan\QaKit\Bwl;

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
    public const SILENT_VERBS = ['call', 'save', 'server', 'say'];

    public const SILENT_EXPECTS = ['response', 'request', 'record', 'fetch', 'email', 'no_email', 'notification', 'says', 'no_says'];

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
        $filled = (string) preg_replace_callback(self::READ, fn (array $m) => $saved[$m[1]] ?? $m[0], $value);

        return self::literal($filled);
    }

    /** `\{` and `\}` as the braces they stand for. */
    public static function literal(string $value): string
    {
        return str_replace(['\{', '\}'], ['{', '}'], $value);
    }
}
