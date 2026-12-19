<?php

namespace Shirahcan\QaKit\Walk;

/**
 * Every resource a walk can make or fetch by name (v0.35.0). ONE list, read by the runner, the audit gate and Porter's
 * writer. The product binds it as a singleton and registers its handlers in a provider.
 */
final class WalkResourceRegistry
{
    /** Words on a make / fetch / advance line that are the step's own, never a handler option. */
    public const META = ['as', 'if_unset', 'operation', 'resource'];

    /**
     * The advance line's own words, stripped ONLY there (v0.72.1). 0.72.0 put them in META, so every make lost its
     * `on=`: `server make activity on={lp}` reached its operation without the page it was for and was refused.
     */
    public const ADVANCE_META = ['what', 'on', 'to'];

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
        return $this->staged($key)?->states() ?? [];
    }

    /**
     * Whichever handler of this key declares its stages: the maker when it does, else the advancer (a resource may make
     * in one class and advance in another).
     */
    public function staged(string $key): ?WalkResourceStates
    {
        foreach ([$this->makers[$key] ?? null, $this->advancers[$key] ?? null] as $r) {
            if ($r instanceof WalkResourceStates) {
                return $r;
            }
        }

        return null;
    }

    /** The sentence saying what else a stage may name (a case's own steps), or null when the list is the whole set. */
    public function openStages(string $key): ?string
    {
        $r = $this->staged($key);
        $open = $r?->describe()['open_stages'] ?? null;

        return is_string($open) && $open !== '' ? $open : null;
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
        // A make that starts at a stage also takes the advancer's own options (a ticket's admin=, who moves it there).
        if ($kind === 'make' && ($params['state'] ?? null) !== null && isset($this->advancers[$key])) {
            foreach ($this->advancers[$key]->advanceOptions() as $name => $o) {
                // The maker's own option of that name wins; the advancer's is checked when it moves the thing.
                $options[$name] ??= ['required' => false] + $o;
            }
        }
        $given = array_diff_key($params, array_flip($kind === 'advance' ? [...self::META, 'what', 'on'] : self::META));
        $given = array_unique(array_map(fn ($k) => explode('.', (string) $k)[0], array_keys($given)));
        $problems = [];
        // v0.72.0: the stage a make starts at (`state=`) or an advance goes to (`to=`), checked against the stages it
        // declares. A value read at run time ({wanted}) is checked then.
        $word = $kind === 'advance' ? 'to' : 'state';
        if ($kind !== 'fetch') {
            $given = array_values(array_diff($given, [$word]));
        }
        $state = $params[$word] ?? null;
        $staged = $this->staged($key);
        if ($staged !== null && $kind !== 'fetch') {
            $states = $staged->states();
            $open = $this->openStages($key);
            if ($kind === 'advance' && ($state === null || $state === '')) {
                $problems[] = "server advance what={$key} needs to= (one of: ".implode(', ', array_keys($states)).($open !== null ? "; or {$open}" : '').').';
            } elseif (is_string($state) && $state !== '' && $open === null && ! str_contains($state, '{') && ! isset($states[$state])) {
                $problems[] = "\"{$state}\" is not a stage of {$key}. Its stages, in order: ".implode(', ', array_keys($states)).'.';
            } elseif ($kind === 'make' && $state !== null && ! isset($this->advancers[$key])) {
                $problems[] = "{$key} cannot be made at a stage yet: nothing can advance it.";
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
                if ($kind === 'make' && isset($this->advancers[$key])) {
                    $out[] = '    state=<stage> makes it already there, through the real flow (stages under server advance what='.$key.').';
                }
            }
        }
        foreach ($this->advancers as $key => $r) {
            $out[] = "- server advance what={$key} on={<name>} to=<stage>: moves the {$key} the walk saved under <name> FORWARD to that stage through the real flow, from where it is now (never back).";
            foreach ($r->advanceOptions() as $name => $o) {
                $out[] = "    {$name}=<{$o['type']}>".(($o['required'] ?? false) ? ' (required)' : '').": {$o['says']}";
            }
            $out[] = '    Its stages, in order:';
            foreach ($this->states($key) as $state => $means) {
                $out[] = "      {$state}: {$means}";
            }
            if (($open = $this->openStages($key)) !== null) {
                $out[] = "      or {$open}";
            }
        }

        return implode("\n", $out);
    }
}
