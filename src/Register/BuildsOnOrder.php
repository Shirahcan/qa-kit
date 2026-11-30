<?php

namespace Shirahcan\QaKit\Register;

/**
 * The order behaviour checks run in (v0.8.0): a check after every check it builds on. Used when checks are written
 * (a cycle is refused, naming it) and when Porter runs everything under a node one by one. A builds-on key outside the
 * given set is a check that already exists elsewhere: it does not affect the order.
 */
final class BuildsOnOrder
{
    /**
     * @param  array<string, list<string>>  $buildsOn  check key => the keys it builds on
     * @return list<string> every key of $buildsOn, each after the keys it builds on; ties keep the given order
     *
     * @throws \InvalidArgumentException naming the cycle
     */
    public static function order(array $buildsOn): array
    {
        $ordered = [];
        $state = []; // key => 1 visiting, 2 done
        $visit = function (string $key, array $path) use (&$visit, &$ordered, &$state, $buildsOn): void {
            if (($state[$key] ?? 0) === 2) {
                return;
            }
            if (($state[$key] ?? 0) === 1) {
                $cycle = array_slice($path, (int) array_search($key, $path, true));
                $cycle[] = $key;
                throw new \InvalidArgumentException('These checks build on each other in a circle: '.implode(' -> ', $cycle).'.');
            }
            $state[$key] = 1;
            foreach ($buildsOn[$key] ?? [] as $dep) {
                if (array_key_exists($dep, $buildsOn)) {
                    $visit($dep, [...$path, $key]);
                }
            }
            $state[$key] = 2;
            $ordered[] = $key;
        };
        foreach (array_keys($buildsOn) as $key) {
            $visit((string) $key, []);
        }

        return $ordered;
    }

    /**
     * Every check that builds on $failed, directly or through another check: what a failed run blocks.
     *
     * @param  array<string, list<string>>  $buildsOn
     * @return list<string>
     */
    public static function dependants(string $failed, array $buildsOn): array
    {
        $out = [];
        $queue = [$failed];
        while ($queue !== []) {
            $current = array_shift($queue);
            foreach ($buildsOn as $key => $deps) {
                if (in_array($current, $deps, true) && ! in_array($key, $out, true) && $key !== $failed) {
                    $out[] = (string) $key;
                    $queue[] = (string) $key;
                }
            }
        }

        return $out;
    }
}
