<?php

namespace Shirahcan\QaKit\Bwl;

/**
 * What a parsed walk MEANS, before anything runs (like PML's diagnose): every `{name}` it reads was saved first, every
 * server step is one the server takes, and on the api engine every step that needs the tab is said out loud (it is a
 * note, not an error: the api engine records those expectations as "needs the tab").
 */
final class BwlAnalyzer
{
    /**
     * @param  list<string>  $given  names the walk starts with (the check's start state, e.g. case, client)
     * @param  'tab'|'api'  $engine
     */
    public function analyze(BwlScript $script, array $given = [], string $engine = 'tab'): BwlScript
    {
        $known = array_fill_keys($given, true);
        $problems = [];
        $ops = Bwl::serverOps();
        foreach ($script->steps as $step) {
            foreach ($this->reads($step->args) as $name) {
                if (! isset($known[$name])) {
                    $problems[] = new BwlProblem($step->line, "{{$name}} is read before anything saved it. Save it first (save {$name} = ..., or server make ... as={$name}).");
                }
            }
            if ($step->verb === 'save') {
                $known[$step->args['name']] = true;
            }
            if ($step->verb === 'server') {
                $op = (string) $step->args['op'];
                if (! isset($ops[$op])) {
                    $problems[] = new BwlProblem($step->line, "\"{$op}\" is not a server step. Use one of: ".implode(', ', array_keys($ops)).'.');
                } elseif ($op === 'make') {
                    if (empty($step->args['params']['operation'])) {
                        $problems[] = new BwlProblem($step->line, 'Name the test-data operation: server make create_test_case as=case ...');
                    }
                    if (! empty($step->args['params']['as'])) {
                        $known[$step->args['params']['as']] = true;
                    }
                } elseif ($op === 'run' && empty($step->args['params']['command'])) {
                    $problems[] = new BwlProblem($step->line, 'Name the scheduled check: server run instalments:advance');
                } elseif (in_array($op, ['pay', 'shift_dates', 'simulate'], true) && empty($step->args['params']['case'])) {
                    $problems[] = new BwlProblem($step->line, "Say which test case: server {$op} case={case} ...");
                }
            }
            if ($engine === 'api' && $step->engine() === 'tab') {
                $problems[] = new BwlProblem($step->line, 'Needs the browser: on the server this step is recorded as not checked.', 'note');
            }
        }

        return $script->with($problems);
    }

    /** One call: parse, then analyze. */
    public function check(string $source, array $given = [], string $engine = 'tab'): BwlScript
    {
        return $this->analyze((new BwlParser)->parse($source), $given, $engine);
    }

    /**
     * @param  array<string, mixed>  $args
     * @return list<string> every {name} the step reads
     */
    private function reads(array $args): array
    {
        $names = [];
        array_walk_recursive($args, function ($v) use (&$names) {
            if (is_string($v) && preg_match_all('/\{([a-z][a-z0-9_]*)\}/', $v, $m)) {
                array_push($names, ...$m[1]);
            }
        });

        return array_values(array_unique($names));
    }
}
