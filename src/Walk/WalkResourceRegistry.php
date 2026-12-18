<?php

namespace Shirahcan\QaKit\Walk;

/**
 * Every resource a walk can make or fetch by name (v0.35.0). ONE list, read by the runner, the audit gate and Porter's
 * writer. The product binds it as a singleton and registers its handlers in a provider.
 */
final class WalkResourceRegistry
{
    /** Words on a make / fetch / advance line that are the step's own, never a handler option. */
    public const META = ['as', 'if_unset', 'operation', 'resource', 'what', 'on'];

    /** @var array<string, WalkResourceMaker> */
    private array $makers = [];

    /** @var array<string, WalkResourceFetcher> */
    private array $fetchers = [];

    /** @var array<string, WalkResourceAdvancer> */
    private array $advancers = [];

    public function register(WalkResource $resource): self
    {
        if ($resource instanceof WalkResourceMaker) {
            $this->makers[$resource->key()] = $resource;
        }
        if ($resource instanceof WalkResourceFetcher) {
            $this->fetchers[$resource->key()] = $resource;
        }
        if ($resource instanceof WalkResourceAdvancer) {
            $this->advancers[$resource->key()] = $resource;
        }

        return $this;
    }

    public function advancer(string $key): ?WalkResourceAdvancer
    {
        return $this->advancers[$key] ?? null;
    }

    /** @return array<string, WalkResourceAdvancer> */
    public function advancers(): array
    {
        return $this->advancers;
    }

    /**
     * The named states (stages, in order) of a resource (v0.72.0), first = the default; empty when it has none.
     *
     * @return array<string, string>
     */
    public function states(string $key): array
    {
        $r = $this->makers[$key] ?? $this->advancers[$key] ?? null;

        return $r instanceof WalkResourceStates ? $r->states() : [];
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
     * Problems with a make, fetch or advance line's options, in words a writer can act on; empty when it is fine.
     *
     * @param  'make'|'fetch'|'advance'  $kind
     * @param  array<string, mixed>  $params  the step's params as parsed (meta words included)
     * @return list<string>
     */
    public function validate(string $key, string $kind, array $params): array
    {
        $list = match ($kind) {
            'make' => $this->makers,
            'advance' => $this->advancers,
            default => $this->fetchers,
        };
        $resource = $list[$key] ?? null;
        if ($resource === null) {
            return ["There is no resource to {$kind} called \"{$key}\". Use one of: ".(implode(', ', array_keys($list)) ?: 'none yet').'.'];
        }
        $d = $resource->describe();
        $options = $resource instanceof WalkResourceAdvancer && $kind === 'advance'
            ? $resource->advanceOptions() : (array) ($d['options'] ?? []);
        $given = array_diff_key($params, array_flip(self::META));
        $given = array_unique(array_map(fn ($k) => explode('.', (string) $k)[0], array_keys($given)));
        $problems = [];
        // v0.72.0: the stage a make starts at (`state=`) or an advance goes to (`to=`), checked against the stages it
        // declares. A value read at run time ({wanted}) is checked then.
        $word = $kind === 'advance' ? 'to' : 'state';
        $given = array_values(array_diff($given, [$word]));
        $state = $params[$word] ?? null;
        if ($resource instanceof WalkResourceStates) {
            $states = $resource->states();
            if ($kind === 'advance' && ($state === null || $state === '')) {
                $problems[] = "server advance what={$key} needs to= (one of: ".implode(', ', array_keys($states)).').';
            } elseif (is_string($state) && $state !== '' && ! str_contains($state, '{') && ! isset($states[$state])) {
                $problems[] = "\"{$state}\" is not a stage of {$key}. Its stages, in order: ".implode(', ', array_keys($states)).'.';
            }
        } elseif ($state !== null && $kind !== 'fetch') {
            $problems[] = "{$key} has no named stages, so {$word}= means nothing on it.";
        }
        if ($kind === 'advance' && empty($params['on'])) {
            $problems[] = "server advance what={$key} needs which one: on={<name>}, saved earlier with as=<name>.";
        }
        if (! ($d['open'] ?? false) || $kind === 'advance') {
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
        if ($this->makers === [] && $this->fetchers === [] && $this->advancers === []) {
            return '';
        }
        $out = ['Resources (server make <resource> / server fetch <resource> / server advance what=<resource> on={name} to=<stage>, options as key=value):'];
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
                // v0.72.0: prefer a named state over hand-written calls when the walk only needs to START there.
                if ($kind === 'make' && $r instanceof WalkResourceStates) {
                    $out[] = '    state=<one of these> makes it already there, through the real flow (stages in order):';
                    foreach ($r->states() as $state => $means) {
                        $out[] = "      {$state}: {$means}";
                    }
                }
            }
        }
        foreach ($this->advancers as $key => $r) {
            $out[] = "- server advance what={$key} on={<name>} to=<stage>: moves the {$key} the walk saved under <name> FORWARD to that stage through the real flow, from where it is now (never back).";
            foreach ($r->advanceOptions() as $name => $o) {
                $out[] = "    {$name}=<{$o['type']}>".(($o['required'] ?? false) ? ' (required)' : '').": {$o['says']}";
            }
            if (! isset($this->makers[$key])) {
                $out[] = '    Its stages, in order:';
                foreach ($r->states() as $state => $means) {
                    $out[] = "      {$state}: {$means}";
                }
            }
        }

        return implode("\n", $out);
    }
}
