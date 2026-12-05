<?php

namespace Shirahcan\QaKit\Walk;

/**
 * Every resource a walk can make or fetch by name (v0.35.0). ONE list, read by the runner, the audit gate and Porter's
 * writer. The product binds it as a singleton and registers its handlers in a provider.
 */
final class WalkResourceRegistry
{
    /** Words on a make / fetch line that are the step's own, never a handler option. */
    public const META = ['as', 'if_unset', 'operation', 'resource'];

    /** @var array<string, WalkResourceMaker> */
    private array $makers = [];

    /** @var array<string, WalkResourceFetcher> */
    private array $fetchers = [];

    public function register(WalkResource $resource): self
    {
        if ($resource instanceof WalkResourceMaker) {
            $this->makers[$resource->key()] = $resource;
        }
        if ($resource instanceof WalkResourceFetcher) {
            $this->fetchers[$resource->key()] = $resource;
        }

        return $this;
    }

    public function maker(string $key): ?WalkResourceMaker
    {
        return $this->makers[$key] ?? null;
    }

    public function fetcher(string $key): ?WalkResourceFetcher
    {
        return $this->fetchers[$key] ?? null;
    }

    /** @return array<string, WalkResourceMaker> */
    public function makers(): array
    {
        return $this->makers;
    }

    /** @return array<string, WalkResourceFetcher> */
    public function fetchers(): array
    {
        return $this->fetchers;
    }

    /**
     * The resource that owns a model class (the proper maker of it), or null.
     */
    public function ownerOf(string $modelClass): ?string
    {
        foreach ($this->makers as $key => $maker) {
            if (in_array($modelClass, $maker->describe()['owns'] ?? [], true)) {
                return $key;
            }
        }

        return null;
    }

    /**
     * Problems with a make or fetch line's options, in words a writer can act on; empty when it is fine.
     *
     * @param  'make'|'fetch'  $kind
     * @param  array<string, mixed>  $params  the step's params as parsed (meta words included)
     * @return list<string>
     */
    public function validate(string $key, string $kind, array $params): array
    {
        $resource = $kind === 'make' ? $this->maker($key) : $this->fetcher($key);
        if ($resource === null) {
            $known = array_keys($kind === 'make' ? $this->makers : $this->fetchers);

            return ["There is no resource to {$kind} called \"{$key}\". Use one of: ".implode(', ', $known).'.'];
        }
        $d = $resource->describe();
        $options = (array) ($d['options'] ?? []);
        $given = array_diff_key($params, array_flip(self::META));
        $given = array_unique(array_map(fn ($k) => explode('.', (string) $k)[0], array_keys($given)));
        $problems = [];
        if (! ($d['open'] ?? false)) {
            $unknown = array_values(array_diff($given, array_keys($options)));
            if ($unknown !== []) {
                $problems[] = "server {$kind} {$key} takes no option ".implode(', ', $unknown).'. Its options: '.(implode(', ', array_keys($options)) ?: 'none').'.';
            }
        }
        foreach ($options as $name => $o) {
            if (($o['required'] ?? false) && ! in_array($name, $given, true)) {
                $problems[] = "server {$kind} {$key} needs {$name}= ({$o['says']}).";
            }
        }

        return $problems;
    }

    /**
     * Every resource, described for Porter's writer.
     */
    public function text(): string
    {
        if ($this->makers === [] && $this->fetchers === []) {
            return '';
        }
        $out = ['Resources (server make <resource> / server fetch <resource>, options as key=value):'];
        foreach (['make' => $this->makers, 'fetch' => $this->fetchers] as $kind => $list) {
            foreach ($list as $key => $r) {
                $d = $r->describe();
                $out[] = "- server {$kind} {$key}: {$d['purpose']} When: {$d['when']} Not when: {$d['when_not']}";
                foreach ((array) ($d['options'] ?? []) as $name => $o) {
                    $out[] = "    {$name}=<{$o['type']}>".(($o['required'] ?? false) ? ' (required)' : '').": {$o['says']}";
                }
                if ($d['open'] ?? false) {
                    $out[] = '    (also takes the record\'s own fields)';
                }
            }
        }

        return implode("\n", $out);
    }
}
