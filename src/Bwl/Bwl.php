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

    /** @var array<string, string> the product's party actions for `server act` (name => what it does), set at boot */
    private static array $actions = [];

    /**
     * The product names the party actions `server act` can run (2026-12-04): each a name and its full description
     * (who does it, its fields, what it causes). Called by the product at boot; the analyzer and the spec read it.
     *
     * @param  array<string, string>  $actions
     */
    public static function useActions(array $actions): void
    {
        ksort($actions);
        self::$actions = $actions;
    }

    /** @return array<string, string> */
    public static function actions(): array
    {
        return self::$actions;
    }

    /** The parties a saved case carries, read as {case}.<party> (2026-12-04). */
    public const PARTIES = ['client', 'consultant', 'employer', 'sponsor'];

    /** @return array<string, array<string, mixed>> */
    public static function expectations(): array
    {
        return self::definition()['expectations'];
    }
}
