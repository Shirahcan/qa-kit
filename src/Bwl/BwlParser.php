<?php

namespace Shirahcan\QaKit\Bwl;

/**
 * Reads a walk, one step per line (`#` starts a comment). Every line it cannot read becomes a located problem, never an
 * exception: a person or the model fixes the walk from the list. Meaning (saved names, server ops, engines) is checked by
 * {@see BwlAnalyzer}.
 */
final class BwlParser
{
    /** The longest `wait_for delay` (v0.44.0): ten minutes. */
    public const DELAY_MAX_MS = 600_000;

    public function parse(string $source): BwlScript
    {
        $steps = [];
        $problems = [];
        foreach (preg_split('/\R/', $source) ?: [] as $i => $raw) {
            $line = $i + 1;
            $text = trim($raw);
            if ($text === '' || str_starts_with($text, '#')) {
                continue;
            }
            try {
                array_push($steps, ...$this->expanded($line, $text, []));
            } catch (\InvalidArgumentException $e) {
                $problems[] = new BwlProblem($line, $e->getMessage());
            }
        }

        return new BwlScript($this->foldHighlightBlocks($steps, $problems), $problems);
    }

    /**
     * One line's steps: itself, or a `server setup <preset> [param=value]` replaced by the preset's steps
     * ({@see BwlSetups}), each carrying the setup line. A preset may use another, at most BwlSetups::DEPTH deep.
     *
     * @param  list<string>  $within  the presets this line is already inside
     * @return list<BwlStep>
     */
    private function expanded(int $line, string $text, array $within): array
    {
        if (preg_match('/^server\s+setup(?:\s+(.*))?$/', $text, $m) !== 1) {
            return [$this->step($line, $text)];
        }
        $form = 'server setup <area/name> [param=value ...]';
        $t = $this->tokens(trim($m[1] ?? ''));
        $name = $this->word($t, 'the preset to set up', $form);
        $given = [];
        foreach ($this->params($t, $form) as $key => $value) {
            $given[(string) $key] = (string) $value;
        }
        if (in_array($name, $within, true)) {
            throw new \InvalidArgumentException("The preset {$name} sets itself up (".implode(' -> ', [...$within, $name]).').');
        }
        if (count($within) >= BwlSetups::DEPTH) {
            throw new \InvalidArgumentException('Presets nest at most '.BwlSetups::DEPTH.' deep ('.implode(' -> ', [...$within, $name]).').');
        }
        $preset = BwlSetups::text($name);
        if ($preset === null) {
            throw new \InvalidArgumentException("There is no preset {$name}.");
        }
        $steps = [];
        foreach (BwlSetups::lines($name, $preset, $given) as $presetLine) {
            try {
                array_push($steps, ...$this->expanded($line, $presetLine, [...$within, $name]));
            } catch (\InvalidArgumentException $e) {
                throw new \InvalidArgumentException("In the preset {$name}, \"{$presetLine}\": ".$e->getMessage(), 0, $e);
            }
        }

        return $steps;
    }

    /**
     * `highlight all [kind=...] [for=...]` / `pick <target> [in ...]` ... / `end highlight` (v0.67.0, owner 2026-12-18:
     * "each target keeps its form including all optional props e.g. in") becomes ONE highlight step that rings every
     * pick at once. The header may also be a while's op (`while highlight all ...`): its picks and end highlight come
     * first, then the steps that run alongside, then end while.
     *
     * @param  list<BwlStep>  $steps
     * @param  list<BwlProblem>  $problems
     * @return list<BwlStep>
     */
    private function foldHighlightBlocks(array $steps, array &$problems): array
    {
        $out = [];
        $open = null;
        foreach ($steps as $step) {
            $isHeader = ($step->verb === 'highlight' && ($step->args['block'] ?? false) === true)
                || ($step->verb === 'while' && ($step->args['op']['verb'] ?? null) === 'highlight' && ($step->args['op']['args']['block'] ?? false) === true);
            if ($open !== null) {
                if ($step->verb === 'pick') {
                    $open['picks'][] = $step->args;
                    $open['raw'][] = $step->raw;

                    continue;
                }
                if ($step->verb === 'end' && ($step->args['what'] ?? null) === 'highlight') {
                    $out[] = $this->closedHighlight($open, $problems);
                    $open = null;

                    continue;
                }
                $problems[] = new BwlProblem($step->line, "Only pick lines belong in the highlight all block opened on line {$open['step']->line}: close it with end highlight first.");
                $out[] = $this->closedHighlight($open, $problems);
                $open = null;
            }
            if ($isHeader) {
                $open = ['step' => $step, 'picks' => [], 'raw' => [$step->raw]];

                continue;
            }
            if ($step->verb === 'pick') {
                $problems[] = new BwlProblem($step->line, 'pick names one element of a highlight all block: open it with highlight all first.');

                continue;
            }
            if ($step->verb === 'end' && ($step->args['what'] ?? null) === 'highlight') {
                $problems[] = new BwlProblem($step->line, 'end highlight with no highlight all before it.');

                continue;
            }
            $out[] = $step;
        }
        if ($open !== null) {
            $problems[] = new BwlProblem($open['step']->line, 'This highlight all block is never closed: add end highlight after its last pick.');
            $out[] = $this->closedHighlight($open, $problems);
        }

        return $out;
    }

    /** One step that rings every pick (`targets`), keeping the header's line, kind and length. */
    private function closedHighlight(array $open, array &$problems): BwlStep
    {
        /** @var BwlStep $head */
        $head = $open['step'];
        if ($open['picks'] === []) {
            $problems[] = new BwlProblem($head->line, 'This highlight all names nothing: list each element on its own line, pick button "..." (in ... as usual).');
        }
        $raw = implode("\n", $open['raw'])."\nend highlight";
        if ($head->verb === 'while') {
            $args = $head->args;
            unset($args['op']['args']['block']);
            $args['op']['args'] += ['all' => true, 'targets' => $open['picks']];

            return new BwlStep($head->line, 'while', $args, $raw);
        }
        $args = $head->args;
        unset($args['block']);

        return new BwlStep($head->line, 'highlight', $args + ['all' => true, 'targets' => $open['picks']], $raw);
    }

    /**
     * Screen sizes a step may be tagged for (v0.54.0, owner 2026-12-08: "tag steps to viewports e.g. viewport=xs,sm"),
     * by the browser's width, on Tailwind's breakpoints so they match how the pages change: the lowest width of each.
     */
    public const VIEWPORTS = ['xs' => 0, 'sm' => 640, 'md' => 768, 'lg' => 1024, 'xl' => 1280];

    /**
     * A trailing `[on xs,sm]`: the step is taken only on those screen sizes and skipped on the others (a phone's "Menu"
     * button a desktop never shows). Lifted off before the step itself is read.
     *
     * @return array{0: string, 1: ?list<string>}
     */
    private function viewports(string $text): array
    {
        if (preg_match('/^(.*\S)\s+\[on\s+([^\]]*)\]\s*$/s', $text, $m) !== 1) {
            return [$text, null];
        }
        $sizes = array_values(array_unique(array_filter(array_map(fn ($s) => strtolower(trim($s)), explode(',', $m[2])), fn ($s) => $s !== '')));
        $unknown = array_diff($sizes, array_keys(self::VIEWPORTS));
        if ($sizes === [] || $unknown !== []) {
            throw new \InvalidArgumentException('"[on '.$m[2].']" names '.($sizes === [] ? 'no screen size' : 'a screen size I do not know ('.implode(', ', $unknown).')')
                .'. The sizes are '.implode(', ', array_keys(self::VIEWPORTS)).', for example [on xs,sm].');
        }

        return [$m[1], $sizes];
    }

    private function step(int $line, string $raw): BwlStep
    {
        [$text, $viewports] = $this->viewports($raw);
        $on = $viewports === null ? [] : ['viewports' => $viewports];
        // v0.47.0: `expect [not] value {= expr }` takes the rest of the line as written (words would split it).
        // v0.60.0: `if [not] value {= expr }` the same way.
        if (preg_match('/^(expect|if)\s+(not\s+)?value(?:\s+(.*))?$/is', $text, $m) === 1) {
            $args = ['what' => 'value'] + (($m[2] ?? '') !== '' ? ['negated' => true] : []) + ['expression' => $this->valueExpression((string) ($m[3] ?? ''))];

            return new BwlStep($line, strtolower($m[1]), self::compiled($args + $on), $raw);
        }
        $t = $this->tokens($text);
        $verb = strtolower((string) array_shift($t)['v']);
        $verbs = Bwl::verbs();
        if (! isset($verbs[$verb])) {
            throw new \InvalidArgumentException("\"{$verb}\" is not a step. The steps are: ".implode(', ', array_keys($verbs)).'.');
        }
        $form = (string) $verbs[$verb]['form'];
        // v0.55.0 (Portify plan flow-tester-passes): `hand over to <person> ["<line>"]` IS an `as` with a line for the
        // tester's card ("Now you are the consultant"), so every engine runs it exactly as it runs `as`.
        if ($verb === 'hand') {
            $args = ['handover' => true] + $this->handOver($t, $form);
            if ($t !== []) {
                throw new \InvalidArgumentException('Unexpected "'.$t[0]['v'].'" at the end. The form is: '.$form);
            }

            return new BwlStep($line, 'as', self::compiled($args + $on), $raw);
        }
        // v0.66.0 (owner 2026-12-18): `while <op>` runs that op alongside the steps up to `end while`. The op is parsed
        // by this same parser, so its own form and rules hold; only say and highlight may run alongside.
        if ($verb === 'while') {
            $rest = trim((string) preg_replace('/^\s*while\s+/i', '', $text));
            if ($rest === '') {
                throw new \InvalidArgumentException('Say what runs alongside: while say "<caption>" or while highlight <role> "<name>". The form is: '.$form);
            }
            $op = $this->step($line, $rest);
            if (! in_array($op->verb, self::WHILE_OPS, true)) {
                throw new \InvalidArgumentException("\"while {$op->verb}\" cannot run alongside other steps: only say or highlight can (a step that changes the page would race the steps after it). The form is: {$form}");
            }

            return new BwlStep($line, 'while', self::compiled(['op' => ['verb' => $op->verb, 'args' => $op->args]] + $on), $raw);
        }
        // v0.66.0: every action rings its target for a moment before it acts; `no-highlight` at the end turns that off.
        // v0.68.0 (owner 2026-12-18): `highlight-for=<n>s` sets how long the ring shows first (700 ms by default).
        $quiet = [];
        $acts = in_array($verb, self::HIGHLIGHTED, true);
        while (($acts || in_array($verb, self::KEEPS_WAIT, true)) && $t !== [] && ! end($t)['q']) {
            $last = (string) end($t)['v'];
            if ($last === 'keep-wait') {
                // v0.78.0 (owner 2026-12-25): a demo video made with loading left out still shows this step's wait,
                // because the wait IS what the viewer should see (Porter writing an answer).
                $quiet['keep_wait'] = true;
            } elseif (! $acts) {
                break;
            } elseif ($last === 'no-highlight') {
                $quiet['no_highlight'] = true;
            } elseif ($last === 'no-wait') {
                // v0.76.0: the next step starts while the page is still taking this one (an upload's Cancel button is
                // only there while the file is on its way; the settle after the upload waited until it was gone).
                $quiet['no_wait'] = true;
            } elseif (preg_match('/^highlight-for=(\d+(?:\.\d+)?)(s|ms)?$/i', $last, $d) === 1) {
                $ms = (int) round(strtolower($d[2] ?? 's') === 'ms' ? (float) $d[1] : (float) $d[1] * 1000);
                if ($ms < 200 || $ms > 10_000) {
                    throw new \InvalidArgumentException('highlight-for is 0.2 to 10 seconds (highlight-for=1.5s). The form is: '.$form);
                }
                $quiet['highlight_ms'] = $ms;
            } elseif (str_starts_with(strtolower($last), 'highlight-for=')) {
                throw new \InvalidArgumentException("\"{$last}\" is not a length: write seconds, like highlight-for=1.5s. The form is: {$form}");
            } else {
                break;
            }
            array_pop($t);
        }
        if (isset($quiet['no_highlight'], $quiet['highlight_ms'])) {
            throw new \InvalidArgumentException('no-highlight and highlight-for say opposite things: keep one. The form is: '.$form);
        }
        $args = $quiet + match ($verb) {
            'as' => ['person' => $this->word($t, 'the person (an email or a saved {name})', $form)],
            // v0.55.0: a flow's story is told in scenes; the card and the run record follow them.
            'scene' => $this->scene($t, $form),
            'ask' => $this->ask($t, $form),
            'goto' => ['path' => $this->path($this->word($t, 'the page path', $form), $form)],
            // v0.51.0: `click twice` is the impatient person (two quick clicks); `type ... slowly` the key-by-key typist.
            // v0.59.0: `in "<words>"` / `in <role> "<name>"` clicks inside that container only (a case's Messages tab,
            // never the sidebar's Messages link that comes first on the page).
            // v0.69.0 (owner 2026-12-18): `click double` is a real double-click (a dblclick a page listens for), never
            // the impatient double press.
            'click' => $this->clickHow($t, $form) + ['target' => $this->target($t, $form)] + $this->within($t, $form),
            'check', 'uncheck', 'sign' => ['target' => $this->target($t, $form)],
            'wait_for' => $this->waitFor($t, $form),
            'type' => ['target' => $this->target($t, $form), 'value' => $this->after($t, '=', 'the value', $form)] + $this->bare($t, 'slowly'),
            'choose' => ['target' => $this->target($t, $form), 'value' => $this->after($t, '=', 'the value', $form)],
            'back' => [],
            'chaos' => $this->chaos($t, $form),
            'network' => $this->network($t, $form),
            'upload' => ['target' => $this->target($t, $form), 'document' => $this->document($this->after($t, '=', 'the test document', $form), $form)],
            'drag' => ['target' => $this->target($t, $form), 'to' => $this->targetAfter($t, 'to', $form)],
            'press' => ['key' => $this->word($t, 'the key', $form)],
            'save' => $this->save($t, $form),
            'call' => $this->call($t, $form),
            'server' => $this->server($t, $form),
            'expect' => $this->expect($t),
            // v0.60.0 (owner 2026-12-15): `if <expect body>` holds the same args as that expect; `else` none.
            'if' => $this->expect($t),
            'else' => [],
            // Read verbs (v0.16.0, Porter work sessions): they change nothing.
            'look' => $this->within($t, $form),
            'watch' => $this->watch($t, $form),
            'console' => [],
            'say' => $this->say($t, $form),
            'highlight' => $this->highlightWhat($t, $form) + $this->within($t, $form) + $this->highlightHow($t, $form),
            // v0.67.0: one element of a `highlight all` block, in a target's full form.
            'pick' => ['target' => $this->target($t, $form)] + $this->within($t, $form),
            'scenario' => $this->scenario($t, $form),
            // 2026-12-04: a demo shows another party's result: the page again, and the email they were sent.
            'reload' => [],
            'silently' => ['person' => $this->silently($t, $form)],
            'end' => ['what' => $this->ended($t, $form)],
            // v0.35.0 (owner 2026-12-05): a loop over a saved list, written out by the server at the cursor.
            'for' => $this->loop($t, $form),
            'show' => $this->show($t, $form),
        };
        if ($t !== []) {
            throw new \InvalidArgumentException('Unexpected "'.$t[0]['v'].'" at the end. The form is: '.$form);
        }

        return new BwlStep($line, $verb, self::compiled($args + $on), $raw);
    }

    /** `{= expr }`, exactly one and nothing else, after `expect [not] value`. */
    private function valueExpression(string $rest): string
    {
        $form = (string) Bwl::expectations()['value']['form'];
        $rest = trim($rest);
        $found = Bwl::expressions($rest);
        if (count($found) !== 1 || $found[0][0] !== $rest || $found[0][1] === '') {
            throw new \InvalidArgumentException("Write the check as one expression in {= }: {$form}");
        }

        return $rest;
    }

    /**
     * Every `{= expr }` a step's values hold, compiled ONCE here into `exprs` (inner text => program), so the browser,
     * which cannot parse PSL, can work it out (v0.47.0). A value that does not compile, or would change something, is
     * refused at parse time, naming the expression.
     *
     * @param  array<string, mixed>  $args
     * @return array<string, mixed>
     */
    private static function compiled(array $args): array
    {
        $exprs = [];
        $problem = null;
        array_walk_recursive($args, function ($v) use (&$exprs, &$problem) {
            if (! is_string($v) || ! str_contains($v, '{=')) {
                return;
            }
            foreach (Bwl::expressions($v) as [$whole, $inner]) {
                try {
                    $exprs[$inner] = \Shirahcan\Pml\Psl\Expression::compile($inner);
                } catch (\Shirahcan\Pml\Psl\PslException $e) {
                    $problem ??= "{$whole} is not an expression I can work out: {$e->getMessage()}";
                }
            }
        });
        if ($problem !== null) {
            throw new \InvalidArgumentException($problem);
        }

        return $exprs === [] ? $args : $args + ['exprs' => $exprs];
    }

    /**
     * An optional bare word (v0.51.0): `click twice ...` before the target, `type ... slowly` after the value.
     *
     * @return array<string, true>
     */
    private function bare(array &$t, string $word): array
    {
        if (($t[0]['v'] ?? null) !== $word || ($t[0]['q'] ?? false)) {
            return [];
        }
        array_shift($t);

        return [$word => true];
    }

    /**
     * `click twice` (two quick presses) or `click double` (a double-click), never both.
     *
     * @return array<string, true>
     */
    private function clickHow(array &$t, string $form): array
    {
        $how = $this->bare($t, 'twice') + $this->bare($t, 'double');
        if (($t[0]['v'] ?? null) === 'twice' && ! ($t[0]['q'] ?? false) || isset($how['twice'], $how['double'])) {
            throw new \InvalidArgumentException('click is either twice (two quick presses) or double (a double-click), not both. The form is: '.$form);
        }

        return $how;
    }

    /** The longest the network may be held per request (v0.51.0): thirty seconds. */
    public const NETWORK_SLOW_MAX_MS = 30_000;

    /** `chaos [n=<1..10>]` (v0.51.0): harmless fidgets, three when not said. */
    private function chaos(array &$t, string $form): array
    {
        if ($t === []) {
            return ['n' => 3];
        }
        $tok = array_shift($t);
        if ($tok['q'] || preg_match('/^n=(\d+)$/', (string) $tok['v'], $m) !== 1 || (int) $m[1] < 1 || (int) $m[1] > 10) {
            throw new \InvalidArgumentException('Say how many fidgets, 1 to 10: '.$form);
        }

        return ['n' => (int) $m[1]];
    }

    /** `network slow <N>s | offline | normal` (v0.51.0): this tab's connection, for the walk only. */
    private function network(array &$t, string $form): array
    {
        $mode = strtolower($this->word($t, 'how the network behaves (slow, offline or normal)', $form));
        if ($mode === 'offline' || $mode === 'normal') {
            return ['mode' => $mode];
        }
        if ($mode !== 'slow') {
            throw new \InvalidArgumentException("\"{$mode}\" is not a network. The form is: {$form}");
        }
        $tok = array_shift($t);
        if ($tok === null || $tok['q'] || preg_match('/^(\d+)s$/i', (string) $tok['v'], $m) !== 1
            || (int) $m[1] < 1 || (int) $m[1] * 1000 > self::NETWORK_SLOW_MAX_MS) {
            throw new \InvalidArgumentException('Say how slow, 1 to 30 seconds per request, e.g. network slow 3s. The form is: '.$form);
        }

        return ['mode' => 'slow', 'ms' => (int) $m[1] * 1000];
    }

    /** `silently as <person>`: the person a silent part acts as. */
    /** `scene <id> "<title>"`: where one scene of a flow's story starts. */
    private function scene(array &$t, string $form): array
    {
        $id = $this->word($t, 'the scene id', $form);
        if (! preg_match('/^[a-z][a-z0-9-]*$/', $id)) {
            throw new \InvalidArgumentException("A scene id is lower-case words with dashes, not \"{$id}\". The form is: {$form}");
        }

        return ['id' => $id, 'title' => trim($this->quoted($t, 'the scene title', $form))];
    }

    /** `hand over to <person> ["<line>"]`. */
    private function handOver(array &$t, string $form): array
    {
        foreach (['over', 'to'] as $w) {
            if (strtolower((string) ($t[0]['v'] ?? '')) !== $w || ($t[0]['q'] ?? false)) {
                throw new \InvalidArgumentException('Write it as: '.$form);
            }
            array_shift($t);
        }
        $person = $this->word($t, 'the person (an email, a saved {name} or {case}.consultant)', $form);
        $line = ($t[0]['q'] ?? false) ? trim((string) array_shift($t)['v']) : null;

        return ['person' => $person] + ($line !== null && $line !== '' ? ['line' => $line] : []);
    }

    /** `ask porter "<question>"`: typed into the assistant's panel as the person acting; `expect says` reads the answer. */
    private function ask(array &$t, string $form): array
    {
        if (strtolower((string) ($t[0]['v'] ?? '')) !== 'porter' || ($t[0]['q'] ?? false)) {
            throw new \InvalidArgumentException('Say who is asked: '.$form);
        }
        array_shift($t);
        $question = trim($this->quoted($t, 'the question', $form));
        if ($question === '') {
            throw new \InvalidArgumentException('Write the question. The form is: '.$form);
        }

        return ['to' => 'porter', 'question' => $question];
    }

    private function silently(array &$t, string $form): string
    {
        if (strtolower((string) ($t[0]['v'] ?? '')) !== 'as' || ($t[0]['q'] ?? false)) {
            throw new \InvalidArgumentException('Say who acts: '.$form);
        }
        array_shift($t);

        return $this->word($t, 'the person (an email, a saved {name} or {case}.consultant)', $form);
    }

    /** The ops a `while` may run alongside its steps (they never change the page). */
    public const WHILE_OPS = ['say', 'highlight'];

    /** The steps besides the actions that may end with `keep-wait` (v0.78.0): they wait for the page too. */
    public const KEEPS_WAIT = ['goto', 'wait_for'];

    /** The actions that ring their target for a moment before acting (v0.66.0), unless `no-highlight`. */
    public const HIGHLIGHTED = ['click', 'type', 'choose', 'check', 'uncheck', 'upload', 'drag', 'sign'];

    /** How a highlight draws attention. */
    public const HIGHLIGHT_KINDS = ['ring', 'flash', 'breathe', 'spotlight'];

    /**
     * What a highlight points at: one element (`<role> "<name>"`), or `all` opening a block of `pick` lines closed by
     * `end highlight` (v0.67.0, owner 2026-12-18), folded into one step by {@see foldHighlightBlocks}.
     *
     * @return array{target: array{0: string, 1: string}}|array{block: true}
     */
    private function highlightWhat(array &$t, string $form): array
    {
        if (($t[0]['v'] ?? null) !== 'all' || ($t[0]['q'] ?? false)) {
            return ['target' => $this->target($t, $form)];
        }
        array_shift($t);
        if ($t !== [] && ! $t[0]['q'] && preg_match('/^(kind|for)=/i', $t[0]['v']) !== 1) {
            throw new \InvalidArgumentException('highlight all opens a block: name each element on its own line, then close it. highlight all [kind=...] [for=...] / pick button "Remove" in "Documents" / pick textbox "Amount" / end highlight.');
        }

        return ['block' => true];
    }

    /** `kind=ring|flash|breathe|spotlight` and `for=<n>s`, in either order: how and how long (ms, 200 to 10 000). */
    private function highlightHow(array &$t, string $form): array
    {
        $out = [];
        while ($t !== [] && ! $t[0]['q'] && preg_match('/^(kind|for)=(.*)$/i', $t[0]['v'], $m) === 1) {
            array_shift($t);
            $key = strtolower($m[1]);
            if (isset($out[$key === 'for' ? 'ms' : 'kind'])) {
                throw new \InvalidArgumentException("{$key}= is given twice. The form is: {$form}");
            }
            if ($key === 'kind') {
                $kind = strtolower(trim($m[2]));
                if (! in_array($kind, self::HIGHLIGHT_KINDS, true)) {
                    throw new \InvalidArgumentException("\"{$kind}\" is not a kind of highlight: ring, flash, breathe or spotlight. The form is: {$form}");
                }
                $out['kind'] = $kind;
            } else {
                if (preg_match('/^(\d+(?:\.\d+)?)(s|ms)?$/i', trim($m[2]), $d) !== 1) {
                    throw new \InvalidArgumentException("\"{$m[2]}\" is not a length: write seconds, like for=2s. The form is: {$form}");
                }
                $ms = (int) round(strtolower($d[2] ?? 's') === 'ms' ? (float) $d[1] : (float) $d[1] * 1000);
                if ($ms < 200 || $ms > 10_000) {
                    throw new \InvalidArgumentException('A highlight lasts 0.2 to 10 seconds (for=2s). The form is: '.$form);
                }
                $out['ms'] = $ms;
            }
        }

        return $out;
    }

    /** `end silently`: only a silent part is ended. */
    private function ended(array &$t, string $form): string
    {
        $what = strtolower($this->word($t, 'what ends (silently, each, if, while or highlight)', $form));
        if (! in_array($what, ['silently', 'each', 'if', 'while', 'highlight'], true)) {
            throw new \InvalidArgumentException("\"end {$what}\" ends nothing. The form is: {$form}");
        }

        return $what;
    }

    /**
     * `for each <item> in {<list>} [at least 1]`.
     *
     * @return array{item: string, list: string, min: int}
     */
    private function loop(array &$t, string $form): array
    {
        if (strtolower((string) ($t[0]['v'] ?? '')) !== 'each' || ($t[0]['q'] ?? false)) {
            throw new \InvalidArgumentException('Say for each: '.$form);
        }
        array_shift($t);
        $item = $this->name($this->word($t, 'the item\'s name', $form), $form);
        if (strtolower((string) ($t[0]['v'] ?? '')) !== 'in' || ($t[0]['q'] ?? false)) {
            throw new \InvalidArgumentException('Say which list, after in: '.$form);
        }
        array_shift($t);
        if (str_starts_with((string) ($t[0]['v'] ?? ''), '[') && ! ($t[0]['q'] ?? false)) {
            return ['item' => $item, 'values' => $this->writtenList($t, $form), 'min' => 0];
        }
        $list = $this->word($t, 'the saved list, as {list}', $form);
        if (preg_match('/^\{([a-z][a-z0-9_]*)\}$/', $list, $m) !== 1) {
            throw new \InvalidArgumentException("\"{$list}\" is not a saved list: write it as {name}. The form is: {$form}");
        }
        if ($m[1] === $item) {
            throw new \InvalidArgumentException("The item and the list are both called {$item}: give the item its own name (for each applicant in {applicants}).");
        }
        $min = 0;
        if ($t !== []) {
            $words = strtolower(implode(' ', array_column(array_splice($t, 0, 3), 'v')));
            if ($words !== 'at least 1') {
                throw new \InvalidArgumentException("\"{$words}\" is not understood after the list. The form is: {$form}");
            }
            $min = 1;
        }

        return ['item' => $item, 'list' => $m[1], 'min' => $min];
    }

    /** A written list holds at most this many values (v0.51.0). */
    public const WRITTEN_LIST_MAX = 20;

    /**
     * `[a, b, c]` (v0.51.0): the rest of the line, words separated by commas, each kept as written.
     *
     * @return list<string>
     */
    private function writtenList(array &$t, string $form): array
    {
        $text = implode(' ', array_column(array_splice($t, 0), 'v'));
        if (preg_match('/^\[(.*)\]$/s', trim($text), $m) !== 1) {
            throw new \InvalidArgumentException('Close the written list with ]: for each role in [client, consultant]. The form is: '.$form);
        }
        $values = array_map('trim', explode(',', $m[1]));
        if (in_array('', $values, true)) {
            throw new \InvalidArgumentException('A written list has an empty value: write words separated by commas, [client, consultant]. The form is: '.$form);
        }
        foreach ($values as $v) {
            if (preg_match('/[\s\[\]"]/', $v) === 1) {
                throw new \InvalidArgumentException("\"{$v}\" is not one word: a written list holds single words (client, CA, 2026-12-24). The form is: {$form}");
            }
        }
        if (count($values) > self::WRITTEN_LIST_MAX) {
            throw new \InvalidArgumentException('A written list holds at most '.self::WRITTEN_LIST_MAX.' values; save a list with a named fetch for more.');
        }

        return $values;
    }

    /** `show email to=<person> template=<slug>`: the email this walk sent, shown in a demo (checked in a test run). */
    private function show(array &$t, string $form): array
    {
        $what = strtolower($this->word($t, 'what to show (email)', $form));
        if ($what !== 'email') {
            throw new \InvalidArgumentException("\"{$what}\" cannot be shown; only an email. The form is: {$form}");
        }

        return ['what' => $what, 'params' => $this->params($t, $form)];
    }

    /** `say "<caption>" [detail "<text>"] [on <role> "<name>"]`: a demo's narration; changes nothing. */
    private function say(array &$t, string $form): array
    {
        $caption = trim($this->quoted($t, 'the caption', $form));
        $detail = null;
        if (($t[0]['v'] ?? null) === 'detail' && ! ($t[0]['q'] ?? false)) {
            array_shift($t);
            $detail = trim($this->quoted($t, 'the detail', $form));
        }
        $target = ($t[0]['v'] ?? null) === 'on' && ! ($t[0]['q'] ?? false) ? $this->targetAfter($t, 'on', $form) : null;

        return ['caption' => $caption, 'detail' => $detail, 'target' => $target];
    }

    /** `scenario "<name>" [detail "<text>"]`: names the next part of a demo that shows several variants; changes nothing. */
    private function scenario(array &$t, string $form): array
    {
        $name = trim($this->quoted($t, 'the scenario name', $form));
        $detail = null;
        if (($t[0]['v'] ?? null) === 'detail' && ! ($t[0]['q'] ?? false)) {
            array_shift($t);
            $detail = trim($this->quoted($t, 'the detail', $form));
        }

        return ['name' => $name, 'detail' => $detail];
    }

    /** `watch click <role> "<name>"`: only a click can be watched (what it would send, cancelled before it leaves). */
    private function watch(array &$t, string $form): array
    {
        $what = strtolower((string) ($t[0]['v'] ?? ''));
        if ($what !== 'click' || ($t[0]['q'] ?? false)) {
            throw new \InvalidArgumentException('Only a click can be watched. The form is: '.$form);
        }
        array_shift($t);

        return ['action' => 'click', 'target' => $this->target($t, $form)];
    }

    /** @return list<array{v: string, q: bool}> words and "quoted strings" (\" inside quotes) */
    private function tokens(string $text): array
    {
        // key="a value with spaces" | "quoted words" | a word
        preg_match_all('/([^\s"]+=)"((?:[^"\\\\]|\\\\.)*)"|"((?:[^"\\\\]|\\\\.)*)"|(\S+)/u', $text, $m, PREG_SET_ORDER);
        $out = [];
        foreach ($m as $x) {
            if (($x[1] ?? '') !== '') {
                $out[] = ['v' => $x[1].self::unquote($x[2]), 'q' => false, 'kv' => true];
            } elseif (isset($x[4]) && $x[4] !== '') {
                $out[] = ['v' => $x[4], 'q' => false];
            } else {
                $out[] = ['v' => self::unquote($x[3]), 'q' => true];
            }
        }
        // An unclosed quote leaves a stray `"` word: say so rather than reading half a name.
        foreach ($out as $tok) {
            if (! $tok['q'] && empty($tok['kv']) && str_contains($tok['v'], '"')) {
                throw new \InvalidArgumentException('A quote is not closed.');
            }
        }

        return $out;
    }

    /**
     * A quoted value's escapes, EXCEPT `\{` and `\}`, which stay escaped so every later reader sees a literal brace
     * and never a {name} to fill (Bwl::fill() / Bwl::literal() turn them into braces at the last moment). Portify
     * 2026-12-05: a walk could not type "Police Clearance - {country}", the pattern an admin really types.
     */
    private static function unquote(string $raw): string
    {
        $kept = str_replace(['\{', '\}'], ["\u{E000}", "\u{E001}"], $raw);

        return str_replace(["\u{E000}", "\u{E001}"], ['\{', '\}'], stripcslashes($kept));
    }

    private function word(array &$t, string $what, string $form): string
    {
        $tok = array_shift($t);
        if ($tok === null || $tok['v'] === '') {
            throw new \InvalidArgumentException("Missing {$what}. The form is: {$form}");
        }

        return $tok['v'];
    }

    private function quoted(array &$t, string $what, string $form): string
    {
        $tok = array_shift($t);
        if ($tok === null || ! $tok['q']) {
            throw new \InvalidArgumentException("Missing {$what} in quotes. The form is: {$form}");
        }

        return $tok['v'];
    }

    /** @return array{0: string, 1: string} role and accessible name */
    private function target(array &$t, string $form): array
    {
        $role = strtolower($this->word($t, 'what to find (a role such as button, link, textbox)', $form));
        if (! in_array($role, Bwl::roles(), true)) {
            throw new \InvalidArgumentException("\"{$role}\" is not something a page shows. Use one of: ".implode(', ', Bwl::roles()).'.');
        }

        return [$role, $this->quoted($t, 'its name', $form)];
    }

    /**
     * `wait_for <role> "<name>"`, or `wait_for event "<name>" [on "<channel>"]` (v0.43.0, plan walk-sync-journal 06,
     * owner 2026-12-06: sync on causes, never on timers): a live push the tab RECEIVES, for a page another person or a
     * queued job changes after the walk's own step has settled.
     *
     * Or `wait_for delay <N>s|<N>m because "<why>"` (v0.44.0, owner 2026-12-06): time passing AS PART OF WHAT IS TESTED
     * (a code that expires, a lockout window, a reminder due later), never to let a page load. The reason is required so
     * the walk says which rule needs the time, and the wait is at most 10 minutes.
     *
     * @return array<string, mixed>
     */
    private function waitFor(array &$t, string $form): array
    {
        if (strtolower((string) ($t[0]['v'] ?? '')) === 'delay' && ! ($t[0]['q'] ?? false)) {
            array_shift($t);
            $tok = array_shift($t);
            if ($tok === null || $tok['q'] || preg_match('/^(\d+)(s|m)$/i', (string) $tok['v'], $m) !== 1) {
                throw new \InvalidArgumentException('Missing how long, e.g. 90s or 2m. The form is: '.$form);
            }
            $ms = (int) $m[1] * (strtolower($m[2]) === 'm' ? 60_000 : 1_000);
            if ($ms < 1_000 || $ms > self::DELAY_MAX_MS) {
                throw new \InvalidArgumentException('A delay is 1 second to 10 minutes. The form is: '.$form);
            }
            if (($t[0]['v'] ?? null) !== 'because' || ($t[0]['q'] ?? false)) {
                throw new \InvalidArgumentException('A delay says why time must pass: because "<the rule that needs it>". Never to wait for a page: every step already waits for the page to settle. The form is: '.$form);
            }
            array_shift($t);

            return ['delay_ms' => $ms, 'because' => $this->quoted($t, 'the reason', $form)];
        }
        if (strtolower((string) ($t[0]['v'] ?? '')) !== 'event' || ($t[0]['q'] ?? false)) {
            return ['target' => $this->target($t, $form)] + $this->waitWithin($t, $form);
        }
        array_shift($t);
        $args = ['event' => $this->quoted($t, 'the event name', $form)];
        if (($t[0]['v'] ?? null) === 'on' && ! ($t[0]['q'] ?? false)) {
            array_shift($t);
            $args['channel'] = $this->quoted($t, 'the channel', $form);
        }

        return $args + $this->waitWithin($t, $form);
    }

    /**
     * A trailing `within=<N>s|<N>m` (v0.75.0, owner 2026-12-21: "wait_for task ..."): how long THIS wait may take
     * before it fails, for what a queued job brings (a draft an AI job writes, an export a worker builds). Any
     * service's job, because the walk waits for what the page shows, never for the job itself. At most 10 minutes;
     * without it the wait is the ordinary settle bound.
     *
     * @return array{within_ms?: int}
     */
    private function waitWithin(array &$t, string $form): array
    {
        $tok = $t[0] ?? null;
        if ($tok === null || $tok['q'] || ! str_starts_with(strtolower((string) $tok['v']), 'within=')) {
            return [];
        }
        array_shift($t);
        if (preg_match('/^within=(\d+)(s|m)$/i', (string) $tok['v'], $m) !== 1) {
            throw new \InvalidArgumentException("\"{$tok['v']}\" is not a length: write seconds or minutes, like within=90s or within=2m. The form is: {$form}");
        }
        $ms = (int) $m[1] * (strtolower($m[2]) === 'm' ? 60_000 : 1_000);
        if ($ms < 1_000 || $ms > self::DELAY_MAX_MS) {
            throw new \InvalidArgumentException('within= is 1 second to 10 minutes. The form is: '.$form);
        }

        return ['within_ms' => $ms];
    }

    private function targetAfter(array &$t, string $keyword, string $form): array
    {
        if (($t[0]['v'] ?? null) !== $keyword) {
            throw new \InvalidArgumentException("Missing \"{$keyword}\". The form is: {$form}");
        }
        array_shift($t);

        return $this->target($t, $form);
    }

    /**
     * `save <name> = <value>`. A raw `record:` query is refused (v0.41.0, plan walk-raw-queries-out 07): the walk's own
     * named fetch saves a record instead.
     *
     * @return array{name: string, value?: string, amount?: string, within?: string, within_target?: array{0: string, 1: string}}
     */
    private function save(array &$t, string $form): array
    {
        $name = $this->name($this->word($t, 'the name', $form), $form);
        // v0.51.0: `save total = amount "Total due" [in ...]` saves the money figure the page shows beside that label.
        if (($t[0]['v'] ?? null) === '=' && ($t[1]['v'] ?? null) === 'amount' && ! ($t[1]['q'] ?? true) && ($t[2]['q'] ?? false)) {
            array_splice($t, 0, 2);

            return ['name' => $name, 'amount' => $this->quoted($t, 'the label the amount is beside', $form)] + $this->within($t, $form);
        }
        $value = $this->rest($this->after($t, '=', 'the value', $form), $t);
        if (str_starts_with(ltrim($value), 'record:')) {
            throw new \InvalidArgumentException("save {$name} = \"record:...\" is a raw query, which a walk never carries: craft a named fetcher for it and write server fetch <its name> [<param>={value} ...] as={$name}.");
        }

        return ['name' => $name, 'value' => $value];
    }

    /**
     * A save's value is the rest of the line, so it reads the same quoted or not (v0.9.3).
     *
     * @param  list<array{v: string, q: bool}>  $t
     */
    private function rest(string $first, array &$t): string
    {
        $words = [$first];
        while ($t !== []) {
            $words[] = array_shift($t)['v'];
        }

        return implode(' ', $words);
    }

    private function after(array &$t, string $keyword, string $what, string $form): string
    {
        if (($t[0]['v'] ?? null) !== $keyword || ($t[0]['q'] ?? true)) {
            throw new \InvalidArgumentException("Missing \"{$keyword}\" and {$what}. The form is: {$form}");
        }
        array_shift($t);
        $tok = array_shift($t);
        if ($tok === null) {
            throw new \InvalidArgumentException("Missing {$what}. The form is: {$form}");
        }

        return $tok['v'];
    }

    private function path(string $path, string $form): string
    {
        if (! str_starts_with($path, '/')) {
            throw new \InvalidArgumentException("A page path starts with /. The form is: {$form}");
        }

        return $path;
    }

    private function document(string $doc, string $form): string
    {
        // v0.53.0 (owner 2026-12-08): `{x}` is a file `server make file ... as=x` made earlier in the walk, with the
        // props the check needs (a passport under another name, an expired one). The tester's card serves the same file.
        if (! preg_match('/^(test:[a-z0-9-]+|\{[a-z][a-z0-9_]*\})$/', $doc)) {
            throw new \InvalidArgumentException("Only TEST documents can be uploaded: a file the walk made ({pp}, from server make file ... as=pp) or a plain specimen (test:passport, test:bank-statement ...). The form is: {$form}");
        }

        return $doc;
    }

    private function name(string $name, string $form): string
    {
        if (! preg_match('/^[a-z][a-z0-9_]*$/', $name)) {
            throw new \InvalidArgumentException("A saved name is lower-case letters, digits and _. The form is: {$form}");
        }

        return $name;
    }

    /** @return array<string, string> key=value words ("quoted" values keep their spaces) */
    private function params(array &$t, string $form): array
    {
        $out = [];
        while ($t !== []) {
            $tok = array_shift($t);
            if ($tok['q'] || ! str_contains($tok['v'], '=')) {
                throw new \InvalidArgumentException('"'.$tok['v'].'" is not key=value. The form is: '.$form);
            }
            [$k, $v] = explode('=', $tok['v'], 2);
            if ($v === '' && ($t[0]['q'] ?? false)) {
                $v = array_shift($t)['v'];
            }
            $out[$k] = $v;
        }

        return $out;
    }

    /** @return array{method: string, path: string, body: array<string, string>} */
    private function call(array &$t, string $form): array
    {
        $method = strtoupper($this->word($t, 'the method', $form));
        if (! in_array($method, ['GET', 'POST', 'PUT', 'PATCH', 'DELETE'], true)) {
            throw new \InvalidArgumentException("\"{$method}\" is not a request method. The form is: {$form}");
        }

        return ['method' => $method, 'path' => $this->path($this->word($t, 'the path', $form), $form), 'body' => $this->params($t, $form)];
    }

    /** @return array{op: string, params: array<string, string>} */
    private function server(array &$t, string $form): array
    {
        $op = $this->word($t, 'the server step (make, fetch, advance, pay, run, shift_dates, simulate, clock)', $form);
        $first = [];
        if ($op === 'run' && $t !== [] && ! str_contains($t[0]['v'], '=')) {
            $first = ['command' => array_shift($t)['v']];
        } elseif ($op === 'make' && $t !== [] && ! str_contains($t[0]['v'], '=')) {
            // A registered resource (`case`, `user`, `record`) or an older operation name (`create_test_case`).
            $first = ['operation' => array_shift($t)['v']];
        } elseif ($op === 'fetch' && $t !== [] && ! str_contains($t[0]['v'], '=')) {
            $first = ['resource' => array_shift($t)['v']];
        }
        // `if_unset` (v0.35.0) is a bare word on make and fetch: only when {as} holds nothing yet.
        if (in_array($op, ['make', 'fetch'], true)) {
            foreach ($t as $i => $tok) {
                if (! $tok['q'] && $tok['v'] === 'if_unset') {
                    unset($t[$i]);
                    $first['if_unset'] = '1';
                }
            }
            $t = array_values($t);
        }

        return ['op' => $op, 'params' => $first + $this->params($t, $form)];
    }

    /** @return array<string, mixed> */
    private function expect(array &$t): array
    {
        $kinds = Bwl::expectations();
        // v0.39.0 (owner 2026-12-06): ONE negation for every check, whatever follows: `expect not <check>` reads the
        // check exactly as its positive form and marks it negated. Engines invert the verdict in one place.
        $negated = false;
        if (($t[0]['v'] ?? null) === 'not' && ! ($t[0]['q'] ?? false)) {
            array_shift($t);
            $negated = true;
        }
        $what = strtolower((string) (array_shift($t)['v'] ?? ''));
        if ($negated && $what === 'not') {
            throw new \InvalidArgumentException('"not not" cancels itself: write the check without either.');
        }
        // v0.41.0 (plan walk-raw-queries-out 07): the old forms are refused, each naming what replaced it.
        if (str_starts_with($what, 'no_')) {
            throw new \InvalidArgumentException("\"{$what}\" is the old negative: write expect not ".substr($what, 3).' (one negation for every check).');
        }
        if ($what === 'record') {
            throw new \InvalidArgumentException('expect record is a raw query, which a walk never carries: craft a named fetcher for it and write expect fetch <its name> [<param>={value} ...] (expect not fetch ... for none).');
        }
        if (! isset($kinds[$what])) {
            throw new \InvalidArgumentException("\"{$what}\" is not something to expect. Use one of: ".implode(', ', array_keys($kinds)).'.');
        }
        $form = (string) $kinds[$what]['form'];
        if ($negated && $what === 'contained') {
            throw new \InvalidArgumentException('expect not contained would ask for mail to reach a real person, which a walk never does: write expect contained.');
        }

        return ['what' => $what] + ($negated ? ['negated' => true] : []) + match ($what) {
            // v0.51.0 (plan bwl-expansion-2026-12-08): money, reach, containment, accessibility and the playful checks.
            'money' => ['label' => $this->quoted($t, 'the label the amount is beside', $form), 'value' => $this->after($t, '=', 'the amount', $form)]
                + $this->within($t, $form),
            'paid' => ['params' => $this->params($t, $form)],
            'contained', 'page_healthy', 'stable', 'loading' => [],
            'reachable' => ['target' => $this->target($t, $form)] + $this->within($t, $form),
            'focus' => ['target' => $this->target($t, $form)],
            'a11y', 'first_person' => $this->within($t, $form),
            'count' => $this->count($t, $form),
            'order' => ['first' => $this->quoted($t, 'the words that come first', $form), 'second' => $this->quotedAfter($t, 'before', 'the words that come second', $form)]
                + $this->within($t, $form),
            'knowledge' => ['slug' => $this->word($t, 'the help entry\'s slug', $form), 'params' => $this->params($t, $form)],
            'quick' => ['seconds' => $this->seconds($t, $form)],
            'toast' => ['words' => $this->quoted($t, 'the words', $form)],
            // `in "<words>"` narrows the look to one banner, card or section (2026-12-01: "this client is no longer in
            // the waiting banner" was written as "the banner is gone", which is false while anyone else waits).
            'link_to' => ['href' => $this->quoted($t, 'the part of the address', $form)]
                + $this->within($t, $form),
            'text' => ['words' => $this->quoted($t, 'the words', $form)]
                + $this->within($t, $form),
            'field' => ['target' => $this->target($t, $form), 'value' => $this->after($t, '=', 'the value', $form)]
                + $this->within($t, $form),
            'visible', 'disabled', 'enabled' => ['target' => $this->target($t, $form)] + $this->within($t, $form),
            // v0.11.0 (owner 2026-12-03): dynamic text (a Porter answer, a drafted note) is checked for its MEANING by a
            // model on the queue, which must quote the content word for word to pass.
            'says' => $this->says($t, $form),
            'request' => $this->request($t, $form),
            // v0.13.0: one field of the last call's answer; rows[field=value] picks the row (owner 2026-12-03).
            'response' => ['path' => $this->word($t, 'the path in the answer', $form), 'value' => $this->after($t, '=', 'the value', $form)],
            'console_errors' => [],
            // The walk's own named fetcher as a check (v0.39.0): its name, then the values it takes.
            'fetch' => ['name' => $this->word($t, 'the name of the walk\'s fetcher', $form), 'params' => $this->params($t, $form)],
            'email', 'notification' => ['params' => $this->params($t, $form)],
        };
    }

    /**
     * An optional `in`: `in "<words>"` (the banner, card or section holding those words) or, since v0.11.0,
     * `in <role> "<name>"` (exactly one container found by its role and accessible name: in dialog "Message your
     * consultant", in row "Cara Writes", in region "Porter"). Owner 2026-12-03: "target specific elements/containers".
     *
     * @return array{within?: string, within_target?: array{0: string, 1: string}}
     */
    private function within(array &$t, string $form): array
    {
        if (($t[0]['v'] ?? null) !== 'in' || ($t[0]['q'] ?? false)) {
            return [];
        }
        array_shift($t);
        if (($t[0]['q'] ?? true) === false) {
            return ['within_target' => $this->target($t, $form)];
        }

        return ['within' => $this->quoted($t, 'the words of the banner, card or section', $form)];
    }

    /**
     * `expect [not] says "<claim>" [about "<question>"] [after "<words>"] [in ...] [from <source>]`, the optional parts
     * in any order. Without `after` the content is already only what is new: the last call's answer, a record made
     * during the walk, or (in the tab) what appeared since the step before.
     * `from` (server walks): `response` (the last call's answer), `response:<path>` (one field of it), or
     * `saved:<name>` (text the walk's own named fetch saved). The raw `"record:..."` source is refused since v0.41.0.
     *
     * @return array{claim: string, about?: string, after?: string, within?: string, within_target?: array{0: string, 1: string}, from?: string}
     */
    private function says(array &$t, string $form): array
    {
        $out = ['claim' => $this->quoted($t, 'what the content must (or must not) convey', $form)];
        while ($t !== []) {
            $key = $t[0]['q'] ? null : $t[0]['v'];
            if ($key === 'after' && ! isset($out['after'])) {
                // v0.11.1 (owner 2026-12-03): only what came after these words (your own question), so earlier text
                // on the page or in the thread is never judged.
                array_shift($t);
                $out['after'] = $this->quoted($t, 'the words the content comes after', $form);
            } elseif ($key === 'about' && ! isset($out['about'])) {
                array_shift($t);
                $out['about'] = $this->quoted($t, 'the question or context', $form);
            } elseif ($key === 'in' && ! isset($out['within']) && ! isset($out['within_target'])) {
                $out += $this->within($t, $form);
            } elseif ($key === 'from' && ! isset($out['from'])) {
                array_shift($t);
                $source = array_shift($t);
                // saved:<name> (v0.39.1): text the walk's own named fetch saved (server fetch <name> ... as=<name>),
                // the replacement for the raw "record:..." source.
                $saved = (bool) preg_match('/^saved:[a-z][a-z0-9_]*$/', $source['v'] ?? '');
                if ($source === null || $source['v'] === ''
                    || (! $source['q'] && ! $saved && $source['v'] !== 'response' && ! str_starts_with($source['v'], 'response:'))
                    || ($source['q'] && ! $saved)) {
                    throw new \InvalidArgumentException('After from, say response, response:<path> or saved:<name> (a value your named fetch saved). The form is: '.$form);
                }
                $out['from'] = $source['v'];
            } else {
                throw new \InvalidArgumentException('"'.$t[0]['v'].'" is not part of this check. The form is: '.$form);
            }
        }

        return $out;
    }

    /** @return array{method: string, path: string, status: int} */
    private function request(array &$t, string $form): array
    {
        $method = strtoupper($this->word($t, 'the method', $form));
        if (! in_array($method, ['GET', 'POST', 'PUT', 'PATCH', 'DELETE'], true)) {
            throw new \InvalidArgumentException("\"{$method}\" is not a request method. The form is: {$form}");
        }
        $path = $this->word($t, 'the part of the path', $form);
        $status = $this->after($t, '->', 'the status', $form);
        if (! preg_match('/^[1-5]\d\d$/', $status)) {
            throw new \InvalidArgumentException("\"{$status}\" is not a status such as 200 or 422. The form is: {$form}");
        }
        $out = ['method' => $method, 'path' => $path, 'status' => (int) $status];
        // v0.51.0: times=N, exactly how many such requests went since the step before (one after a double press).
        if ($t !== [] && ! $t[0]['q'] && str_starts_with($t[0]['v'], 'times=')) {
            $n = substr(array_shift($t)['v'], 6);
            if (preg_match('/^(0|[1-9]\d?)$/', $n) !== 1) {
                throw new \InvalidArgumentException("\"times={$n}\" is not a count such as times=1. The form is: {$form}");
            }
            $out['times'] = (int) $n;
        }

        return $out;
    }

    /**
     * `count <role> ["<words in its name>"] = <N> [in ...]` (v0.51.0). N is a number or a saved {name}.
     *
     * @return array<string, mixed>
     */
    private function count(array &$t, string $form): array
    {
        $role = strtolower($this->word($t, 'what to count (a role such as row, button, link)', $form));
        if (! in_array($role, Bwl::roles(), true)) {
            throw new \InvalidArgumentException("\"{$role}\" is not something a page shows. Use one of: ".implode(', ', Bwl::roles()).'.');
        }
        $name = ($t[0]['q'] ?? false) ? array_shift($t)['v'] : null;
        $n = $this->after($t, '=', 'how many', $form);
        if (preg_match('/^(\d{1,4}|\{[a-z][a-z0-9_.]*\})$/', $n) !== 1) {
            throw new \InvalidArgumentException("\"{$n}\" is not a count: write a number or a saved {name}. The form is: {$form}");
        }

        return ['role' => $role] + ($name !== null ? ['name' => $name] : []) + ['count' => $n] + $this->within($t, $form);
    }

    private function quotedAfter(array &$t, string $keyword, string $what, string $form): string
    {
        if (($t[0]['v'] ?? null) !== $keyword || ($t[0]['q'] ?? true)) {
            throw new \InvalidArgumentException("Missing \"{$keyword}\". The form is: {$form}");
        }
        array_shift($t);

        return $this->quoted($t, $what, $form);
    }

    /** `<N>s`, 1 to 60 (v0.51.0, expect quick). */
    private function seconds(array &$t, string $form): int
    {
        $tok = array_shift($t);
        if ($tok === null || $tok['q'] || preg_match('/^(\d+)s$/i', (string) $tok['v'], $m) !== 1 || (int) $m[1] < 1 || (int) $m[1] > 60) {
            throw new \InvalidArgumentException('Say how quick, 1 to 60 seconds, e.g. expect quick 2s. The form is: '.$form);
        }

        return (int) $m[1];
    }
}
