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
    public function analyze(BwlScript $script, array $given = [], string $engine = 'tab', bool $story = false): BwlScript
    {
        $known = array_fill_keys($given, true);
        $problems = [];
        $ops = Bwl::serverOps();
        $silent = null;
        /** @var list<array{item: string, line: int}> $loops open loops, innermost last (v0.35.0) */
        $loops = [];
        /** @var list<array{line: int, else: bool, loops: int}> $ifs open ifs, innermost last (v0.60.0) */
        $ifs = [];
        /** @var list<array{line: int, loops: int, ifs: int}> $whiles open whiles, at most one (v0.66.0) */
        $whiles = [];
        /** @var array<string, int> $scenes scene id => the line it was first used on (v0.55.0) */
        $scenes = [];
        foreach ($script->steps as $step) {
            if ($step->verb === 'scene') {
                $id = (string) ($step->args['id'] ?? '');
                if (isset($scenes[$id])) {
                    $problems[] = new BwlProblem($step->line, "Scene \"{$id}\" already started on line {$scenes[$id]}: each scene id is used once.");
                }
                $scenes[$id] ??= $step->line;
            }
            foreach ($this->loopItemsInExpressions($step->args, $loops) as $item) {
                $problems[] = new BwlProblem($step->line, "An expression cannot read the loop's item {$item}: save what you need from it first (save x = \"{{$item}.amount}\") and read x.");
            }
            foreach ($this->reads($step->args) as $read) {
                $name = Bwl::head($read);
                if (! isset($known[$name])) {
                    $problems[] = new BwlProblem($step->line, $read === $name
                        ? "{{$name}} is read before anything saved it. Save it first (save {$name} = ..., or server make ... as={$name})."
                        : "{{$read}} is read before anything saved {{$name}}. Save it first (server fetch ... as={$name}).");
                }
            }
            // A loop (v0.35.0): opened by for each, closed by end each, at most two deep; its item is known inside only.
            if ($step->verb === 'for') {
                $item = (string) $step->args['item'];
                $list = (string) ($step->args['list'] ?? '');
                // A written list (v0.51.0) needs nothing saved.
                if (! isset($step->args['values']) && ! isset($known[$list])) {
                    $problems[] = new BwlProblem($step->line, "{{$list}} is looped over before anything saved it. Fetch it first: server fetch <a named fetch that picks all> as={$list}.");
                }
                if (isset($known[$item])) {
                    $problems[] = new BwlProblem($step->line, "{{$item}} is already a saved name: give the loop's item its own name.");
                }
                if (count($loops) >= 2) {
                    $problems[] = new BwlProblem($step->line, 'A loop may hold one more loop, no deeper (lines '.implode(', ', array_column($loops, 'line')).' are open).');
                }
                $loops[] = ['item' => $item, 'line' => $step->line];
                $known[$item] = true;
            } elseif ($step->verb === 'end' && ($step->args['what'] ?? '') === 'each') {
                $open = array_pop($loops);
                if ($open === null) {
                    $problems[] = new BwlProblem($step->line, 'end each with no for each before it.');
                } else {
                    unset($known[$open['item']]);
                    if ($silent !== null && $silent > $open['line']) {
                        $problems[] = new BwlProblem($step->line, "The silent part opened inside this loop (line {$silent}) is still open: end silently before end each.");
                    }
                }
            }
            // A conditional (v0.60.0): if ... [else ...] end if, one else at most, closed before the loop around it.
            if ($step->verb === 'if') {
                $ifs[] = ['line' => $step->line, 'else' => false, 'loops' => count($loops)];
            } elseif ($step->verb === 'else') {
                $top = array_key_last($ifs);
                if ($top === null) {
                    $problems[] = new BwlProblem($step->line, 'else with no if before it.');
                } elseif ($ifs[$top]['else']) {
                    $problems[] = new BwlProblem($step->line, "The if on line {$ifs[$top]['line']} already has an else: one else per if.");
                } else {
                    $ifs[$top]['else'] = true;
                }
            } elseif ($step->verb === 'end' && ($step->args['what'] ?? '') === 'if') {
                $open = array_pop($ifs);
                if ($open === null) {
                    $problems[] = new BwlProblem($step->line, 'end if with no if before it.');
                } elseif ($open['loops'] !== count($loops)) {
                    $problems[] = new BwlProblem($step->line, "The if on line {$open['line']} and a loop cross: close the inner one first.");
                }
            } elseif ($step->verb === 'end' && ($step->args['what'] ?? '') === 'each' && $ifs !== [] && end($ifs)['loops'] > count($loops)) {
                $problems[] = new BwlProblem($step->line, 'The if on line '.end($ifs)['line'].' opened inside this loop is still open: end if before end each.');
            }
            // A while (v0.66.0): its op runs alongside the steps up to end while. Never another while inside one, and
            // closed before a loop or an if around it closes (blocks nest, they never cross).
            if ($step->verb === 'while') {
                if ($whiles !== []) {
                    $problems[] = new BwlProblem($step->line, "A while cannot hold another while (the one on line {$whiles[0]['line']} is still open): end while first.");
                }
                $whiles[] = ['line' => $step->line, 'loops' => count($loops), 'ifs' => count($ifs)];
            } elseif ($step->verb === 'end' && ($step->args['what'] ?? '') === 'while') {
                $open = array_pop($whiles);
                if ($open === null) {
                    $problems[] = new BwlProblem($step->line, 'end while with no while before it.');
                } elseif ($open['loops'] !== count($loops) || $open['ifs'] !== count($ifs)) {
                    $problems[] = new BwlProblem($step->line, "The while on line {$open['line']} and a loop or an if cross: close the inner one first.");
                }
            } elseif ($step->verb === 'end' && in_array($step->args['what'] ?? '', ['each', 'if'], true) && $whiles !== []
                && (end($whiles)['loops'] > count($loops) || end($whiles)['ifs'] > count($ifs))) {
                $problems[] = new BwlProblem($step->line, 'The while on line '.end($whiles)['line'].' opened inside this block is still open: end while first.');
            }
            if ($step->verb === 'save') {
                $known[$step->args['name']] = true;
            }
            // Who: an email, a saved name ({client}), or (who is told) every admin. A role word or a placeholder names
            // nobody the server can find (v0.9.5).
            $who = match (true) {
                // `as guest`: nobody signed in, the way a payer with no account opens their link (v0.10.10).
                $step->verb === 'as' && ($step->args['person'] ?? '') === 'guest' => null,
                $step->verb === 'as' => [(string) ($step->args['person'] ?? ''), false],
                in_array($step->verb, ['expect', 'if'], true) && in_array($step->args['what'] ?? null, ['email', 'notification'], true)
                    => [(string) ($step->args['params']['to'] ?? ''), true],
                $step->verb === 'show' => [(string) ($step->args['params']['to'] ?? ''), true],
                $step->verb === 'silently' => [(string) ($step->args['person'] ?? ''), false],
                default => null,
            };
            if ($who !== null && $who[0] !== '' && ! $this->namesSomeone($who[0], $who[1])) {
                $problems[] = new BwlProblem($step->line, "\"{$who[0]}\" is nobody: say who by their email, a saved name ({client}, {me}) or a party of a saved case ({case}.consultant)".($who[1] ? ', or to=admins for every admin.' : '.'));
            }
            if ($step->verb === 'server') {
                $op = (string) $step->args['op'];
                if (! isset($ops[$op])) {
                    $problems[] = new BwlProblem($step->line, "\"{$op}\" is not a server step. Use one of: ".implode(', ', array_keys($ops)).'.');
                } elseif ($op === 'make' || $op === 'fetch') {
                    $p = $step->args['params'];
                    if ($op === 'make' && empty($p['operation'])) {
                        $problems[] = new BwlProblem($step->line, 'Name what to make: server make case ... as=case, or the walk\'s own named make: server make <name> ... as=<name>.');
                    }
                    if ($op === 'fetch' && empty($p['resource'])) {
                        $problems[] = new BwlProblem($step->line, 'Name what to fetch: server fetch case ... as=case, or the walk\'s own named fetch: server fetch <name> ... as=<name>.');
                    }
                    if (($op === 'fetch' || ! empty($p['if_unset'])) && empty($p['as'])) {
                        $problems[] = new BwlProblem($step->line, $op === 'fetch' ? 'Save what is fetched: add as=<name>.' : 'if_unset needs as=<name>: it makes only when {name} holds nothing yet.');
                    }
                    // Walks never carry raw queries (Portify plan walk-named-fetchers, owner 2026-12-06): the server crafts a
                    // named fetcher that belongs to the walk, and the line names it.
                    if (($p['operation'] ?? $p['resource'] ?? '') === 'record') {
                        $problems[] = new BwlProblem($step->line, "server {$op} record is a raw query, which a walk never carries: craft a named fetcher for it and write server {$op} <its name>.");
                    }
                    if (! empty($p['as'])) {
                        $known[$p['as']] = true;
                    }
                } elseif ($op === 'advance') {
                    // v0.72.0 (owner 2026-12-18): server advance what=<kind> on={<name>} to=<stage> [its options].
                    $p = $step->args['params'];
                    if (empty($p['what']) || empty($p['to'])) {
                        $problems[] = new BwlProblem($step->line, 'Say what kind of thing and the stage to move it to: server advance what=case on={case} to=<stage>');
                    }
                    if (! preg_match(Bwl::READ, (string) ($p['on'] ?? ''))) {
                        $problems[] = new BwlProblem($step->line, 'Say which one with on={<name>}, a name the walk saved earlier with as=<name>.');
                    }
                    if (! empty($p['as'])) {
                        $known[$p['as']] = true;
                    }
                } elseif ($op === 'run' && empty($step->args['params']['command'])) {
                    $problems[] = new BwlProblem($step->line, 'Name the scheduled check: server run instalments:advance');
                } elseif ($op === 'pay') {
                    // A payment belongs to a case, a consultant's own subscription, a client's own subscription, or (a
                    // guest paying a link they were emailed) the address it went to (2026-12-02, v0.10.10).
                    $p = $step->args['params'];
                    if (empty($p['case']) && empty($p['consultant']) && empty($p['client']) && empty($p['to'])) {
                        $problems[] = new BwlProblem($step->line, "Say what is paid for: server pay case={case} ..., a consultant's own subscription what=... consultant={consultant}, a client's own subscription what=tracker client={client}, or a link someone was emailed what=sponsor_link to=<their address>");
                    }
                    if (! empty($p['as'])) {
                        $known[$p['as']] = true;
                    }
                } elseif ($op === 'clock') {
                    // v0.12.0 (owner 2026-12-03): the walk's own clock moves on; time never goes back, at most 60 days.
                    $p = $step->args['params'];
                    if (isset($p['to'])) {
                        // v0.51.0: forward to a moment; the server refuses one in the past or past 60 days, on the walk's clock.
                        $zone = (string) ($p['zone'] ?? '');
                        if (isset($p['by'])) {
                            $problems[] = new BwlProblem($step->line, 'Move the clock by= OR to=, never both.');
                        } elseif (preg_match('/^\d{4}-\d{2}-\d{2}(T\d{2}:\d{2})?$/', (string) $p['to']) !== 1 && ! str_contains((string) $p['to'], '{')) {
                            $problems[] = new BwlProblem($step->line, "\"{$p['to']}\" is not a moment: write to=2026-12-24 or to=2026-12-24T09:00 (zone=America/Toronto optional).");
                        } elseif ($zone !== '' && ! in_array($zone, \DateTimeZone::listIdentifiers(\DateTimeZone::ALL_WITH_BC), true) && ! str_contains($zone, '{')) {
                            $problems[] = new BwlProblem($step->line, "\"{$zone}\" is not a time zone: write one like America/Toronto.");
                        }
                    } elseif (preg_match('/^([1-9]\d*)([hdw])$/', (string) ($p['by'] ?? ''), $m) !== 1
                        || (int) $m[1] * ['h' => 1, 'd' => 24, 'w' => 168][$m[2]] > 60 * 24) {
                        $problems[] = new BwlProblem($step->line, 'Say how far to move the clock, forward and at most 60 days: by=36h, by=3d or by=2w (or to a moment: to=2026-12-24)');
                    }
                } elseif ($op === 'simulate' && (str_starts_with((string) ($step->args['params']['event'] ?? ''), 'email_')
                    || in_array($step->args['params']['event'] ?? null, ['mail_down', 'mail_restored', 'setup_fails', 'setup_restored', 'ai_down', 'ai_restored'], true))) {
                    // v0.26.0: something happening to an email is about the address it went to, not a case. v0.54.3:
                    // so is the mail service failing for one test address (mail_down [minutes=N]) and recovering;
                    // v0.54.4: and a test applicant's account setup failing (setup_fails) and working again.
                    // v0.77.0: and the AI service not answering one test admin (ai_down [minutes=N]), and answering again.
                    if (empty($step->args['params']['to'])) {
                        $problems[] = new BwlProblem($step->line, 'Say which address the email went to: server simulate event=email_rejected to={client.email} ...');
                    }
                } elseif ($op === 'test_calendar') {
                    // v0.48.0: a TEST calendar connected for a test consultant through the real connect flow.
                    $p = $step->args['params'];
                    if (empty($p['person']) || ! in_array($p['provider'] ?? '', ['google', 'microsoft', 'zoom'], true) || empty($p['as'])) {
                        $problems[] = new BwlProblem($step->line, 'Say whose calendar, which provider, and where to save it: server test_calendar person={consultant} provider=google zone=Europe/London as=cal');
                    } else {
                        $known[$p['as']] = true;
                    }
                } elseif ($op === 'busy') {
                    // v0.48.0: blocks="" clears; each block is "<day> HH:MM-HH:MM [Zone]", separated by |.
                    $p = $step->args['params'];
                    if (empty($p['calendar']) || ! array_key_exists('blocks', $p)) {
                        $problems[] = new BwlProblem($step->line, 'Say which calendar and its busy times: server busy calendar={cal} blocks="Mon 09:00-11:00 | Tue 14:00-15:30 America/Vancouver" (blocks="" clears them).');
                    } else {
                        foreach (array_filter(array_map('trim', explode('|', (string) $p['blocks'])), fn ($b) => $b !== '') as $block) {
                            if (preg_match('#^(Mon|Tue|Wed|Thu|Fri|Sat|Sun|\d{4}-\d{2}-\d{2})\s+\d{1,2}:\d{2}\s*-\s*\d{1,2}:\d{2}(\s+[A-Za-z_]+(/[A-Za-z0-9_+\-]+)*)?$#', $block) !== 1) {
                                $problems[] = new BwlProblem($step->line, "\"{$block}\" is not a busy time: write a day (Mon..Sun or YYYY-MM-DD), a start and an end, and optionally a zone: \"Tue 14:00-15:30 America/Vancouver\".");
                            }
                        }
                    }
                } elseif ($op === 'availability') {
                    // v0.50.0: a TEST consultant's weekly hours in a zone; hours="" closes every day.
                    $p = $step->args['params'];
                    if (empty($p['person']) || ! array_key_exists('hours', $p)) {
                        $problems[] = new BwlProblem($step->line, 'Say whose hours and what they are: server availability person={consultant} hours="Mon-Fri 09:00-17:00 | Sat 10:00-12:00" zone=America/Toronto (hours="" closes every day).');
                    } else {
                        foreach (array_filter(array_map('trim', explode('|', (string) $p['hours'])), fn ($h) => $h !== '') as $row) {
                            if (preg_match('#^(Mon|Tue|Wed|Thu|Fri|Sat|Sun)(-(Mon|Tue|Wed|Thu|Fri|Sat|Sun))?(,(Mon|Tue|Wed|Thu|Fri|Sat|Sun)(-(Mon|Tue|Wed|Thu|Fri|Sat|Sun))?)*\s+\d{1,2}:\d{2}\s*-\s*\d{1,2}:\d{2}$#', $row) !== 1) {
                                $problems[] = new BwlProblem($step->line, "\"{$row}\" is not working hours: write days and a time, like \"Mon-Fri 09:00-17:00\" or \"Tue,Thu 18:00-20:00\".");
                            }
                        }
                    }
                    $zone = (string) ($p['zone'] ?? '');
                    if ($zone !== '' && ! in_array($zone, \DateTimeZone::listIdentifiers(\DateTimeZone::ALL_WITH_BC), true) && ! str_contains($zone, '{')) {
                        $problems[] = new BwlProblem($step->line, "\"{$zone}\" is not a time zone: write one like America/Toronto.");
                    }
                } elseif ($op === 'calendar_access') {
                    $p = $step->args['params'];
                    if (empty($p['calendar']) || ! in_array((string) ($p['lost'] ?? ''), ['true', 'false'], true)) {
                        $problems[] = new BwlProblem($step->line, 'Say which calendar and whether it lost access: server calendar_access calendar={cal} lost=true');
                    }
                } elseif ($op === 'tab_zone') {
                    // v0.49.0: an IANA zone, or "" for the device's own.
                    $zone = (string) ($step->args['params']['zone'] ?? '');
                    if (! array_key_exists('zone', $step->args['params']) || ($zone !== '' && ! in_array($zone, \DateTimeZone::listIdentifiers(\DateTimeZone::ALL_WITH_BC), true) && ! str_contains($zone, '{'))) {
                        $problems[] = new BwlProblem($step->line, 'Name the tab\'s time zone: server tab_zone zone=Asia/Tokyo (zone="" puts the device\'s back).');
                    }
                } elseif ($op === 'call_event') {
                    // v0.48.0: something happens in a TEST call, through the video service's real event handling.
                    $p = $step->args['params'];
                    $type = (string) ($p['type'] ?? '');
                    // v0.65.0: and what a person does INSIDE it (multi-party test calls): chat, react, hand,
                    // lower_hand, mute, unmute; ask / upload a document by its checklist slot.
                    $types = ['joined', 'left', 'ended', 'transcript', 'transcript_failed', 'chat', 'react', 'hand', 'lower_hand', 'mute', 'unmute', 'ask', 'upload'];
                    if (empty($p['meeting']) || ! in_array($type, $types, true)) {
                        $problems[] = new BwlProblem($step->line, 'Say which call and what happens: server call_event meeting={meeting} type='.implode('|', $types));
                    } elseif ($type === 'chat' && trim((string) ($p['text'] ?? '')) === '') {
                        $problems[] = new BwlProblem($step->line, 'Say what they write: server call_event meeting={meeting} type=chat person={client} text="Is my passport enough?"');
                    } elseif (in_array($type, ['ask', 'upload'], true) && trim((string) ($p['slot'] ?? '')) === '') {
                        $problems[] = new BwlProblem($step->line, "Name the document by its checklist slot: server call_event meeting={meeting} type={$type} slot=\"Passport\"");
                    } elseif (in_array($type, ['joined', 'left'], true) && empty($p['person'])) {
                        $problems[] = new BwlProblem($step->line, "Say who {$type}: server call_event meeting={meeting} type={$type} person={client}");
                    } elseif ($type === 'transcript' && empty($p['script']) && empty($p['lines'])) {
                        $problems[] = new BwlProblem($step->line, 'Say what was said: script=consultation (short-call, document-review) or lines="Host: Hello | Guest: Hi"');
                    }
                } elseif ($op === 'call_now') {
                    // v0.62.0: a test call's room opens now (the host reschedules it a couple of minutes ahead).
                    $p = $step->args['params'];
                    $in = (string) ($p['in'] ?? '2');
                    if (empty($p['meeting']) && empty($p['case'])) {
                        $problems[] = new BwlProblem($step->line, 'Say which call: server call_now case={case} as=call (books the case\'s call if it is not yet) or meeting={meeting}');
                    } elseif (preg_match('/^\d+$/', $in) !== 1 || (int) $in < 1 || (int) $in > 30) {
                        $problems[] = new BwlProblem($step->line, 'Say how soon it starts, 1 to 30 minutes: server call_now case={case} as=call in=2');
                    }
                    if (! empty($p['as'])) {
                        $known[$p['as']] = true;
                    }
                } elseif ($op === 'reply') {
                    // v0.42.0: a test person replies to an email they were sent; the email is found by its address and template.
                    $p = $step->args['params'];
                    if (empty($p['to']) || empty($p['template'])) {
                        $problems[] = new BwlProblem($step->line, 'Say which email is answered: server reply to=<the test address it went to> template=<its slug> says="..."');
                    } elseif (! $this->namesSomeone((string) $p['to'], false)) {
                        $problems[] = new BwlProblem($step->line, "\"{$p['to']}\" is nobody: say whose email by their address or a saved name ({client.email}).");
                    }
                    if (empty($p['says']) && empty($p['attach']) && empty($p['attach.0'])) {
                        $problems[] = new BwlProblem($step->line, 'A reply says something or attaches a test document: says="..." or attach="test:<kind>".');
                    }
                } elseif (in_array($op, ['shift_dates', 'simulate'], true) && empty($step->args['params']['case'])) {
                    $problems[] = new BwlProblem($step->line, "Say which test case: server {$op} case={case} ...");
                }
            }
            // A silent part (2026-12-04): opened once, closed once, holding only requests and their checks.
            if ($step->verb === 'silently') {
                if ($silent !== null) {
                    $problems[] = new BwlProblem($step->line, "A silent part is already open (line {$silent}): end silently first; they do not nest.");
                }
                $silent = $step->line;
            } elseif ($step->verb === 'end' && ($step->args['what'] ?? '') === 'silently') {
                if ($silent === null) {
                    $problems[] = new BwlProblem($step->line, 'end silently with no silently as before it.');
                }
                $silent = null;
            } elseif ($silent !== null && ! in_array($step->verb, [...Bwl::SILENT_VERBS, 'for', 'end', 'else'], true)
                && ! (in_array($step->verb, ['expect', 'if'], true) && in_array($step->args['what'] ?? null, Bwl::SILENT_EXPECTS, true))) {
                // Built from the constants, so the message never names a form the parser refuses (2026-12-06: it still said
                // "record" and "no_email", both refused since v0.41.0).
                $problems[] = new BwlProblem($step->line, "\"{$step->verb}\" cannot run in a silent part (line {$silent}): only "
                    .implode(', ', Bwl::SILENT_VERBS).' and expect '.implode(' / ', Bwl::SILENT_EXPECTS).' (expect not ... for any of them). End it first (end silently).');
            }
            // An if's check is an expect's check (v0.60.0): the same rules hold for what it names.
            if ($step->verb === 'expect' || $step->verb === 'if') {
                $this->expectProblems($step, $problems);
            }
            if ($step->verb === 'show' && (empty($step->args['params']['to']) || empty($step->args['params']['template']))) {
                $problems[] = new BwlProblem($step->line, 'Say whose email and which: show email to={client} template=<slug>.');
            }
            // A `while say` (v0.66.0) is held to the same caption rules as a say.
            $said = $step->verb === 'say' ? $step->args : (($step->verb === 'while' && ($step->args['op']['verb'] ?? null) === 'say') ? (array) $step->args['op']['args'] : null);
            if ($said !== null) {
                // A demo's narration (2026-12-03): a caption a viewer reads at a glance, a detail they can still follow.
                $caption = (string) ($said['caption'] ?? '');
                $detail = (string) ($said['detail'] ?? '');
                if ($caption === '') {
                    $problems[] = new BwlProblem($step->line, 'The caption is empty: say in a few words what happens, e.g. say "The client pays by card".');
                } elseif (mb_strlen($caption) > 80) {
                    $problems[] = new BwlProblem($step->line, 'The caption is long ('.mb_strlen($caption).' characters): keep it under 80 and move the rest into detail "...".', 'warning');
                }
                if (mb_strlen($detail) > 400) {
                    $problems[] = new BwlProblem($step->line, 'The detail is long ('.mb_strlen($detail).' characters): keep it to one to three sentences, under 400.', 'warning');
                }
            }
            if ($step->verb === 'scenario') {
                // A named part of a demo (2026-12-03): a short name the bar shows as "Scenario 2 of 3: <name>".
                $name = (string) ($step->args['name'] ?? '');
                if ($name === '') {
                    $problems[] = new BwlProblem($step->line, 'The scenario has no name: say which variant it shows, e.g. scenario "Paying in instalments".');
                } elseif (mb_strlen($name) > 60) {
                    $problems[] = new BwlProblem($step->line, 'The scenario name is long ('.mb_strlen($name).' characters): keep it under 60 and move the rest into detail "...".', 'warning');
                }
                if (mb_strlen((string) ($step->args['detail'] ?? '')) > 300) {
                    $problems[] = new BwlProblem($step->line, 'The scenario detail is long: keep it to one or two sentences, under 300.', 'warning');
                }
            }
            if ($engine === 'api' && $step->engine() === 'tab') {
                $problems[] = new BwlProblem($step->line, 'Needs the browser: on the server this step is recorded as not checked.', 'note');
            }
        }
        if ($silent !== null) {
            $problems[] = new BwlProblem($silent, 'This silent part is never closed: add end silently after its last request, or the walk is invalid.');
        }
        foreach ($ifs as $open) {
            $problems[] = new BwlProblem($open['line'], 'This if is never closed: add end if after its last step.');
        }
        foreach ($whiles as $open) {
            $problems[] = new BwlProblem($open['line'], 'This while is never closed: add end while after the last step that runs alongside it.');
        }
        foreach ($loops as $open) {
            $problems[] = new BwlProblem($open['line'], 'This loop is never closed: add end each after its last step.');
        }
        if ($story) {
            $problems = [...$problems, ...$this->storyProblems($script)];
        }

        return $script->with($problems);
    }

    /**
     * The steps of a script that could CHANGE something (v0.16.0, Porter work sessions): every step whose verb is not
     * marked `read_only` in verbs.json. A browse script Porter writes to read a page must come back with none.
     *
     * @return list<BwlProblem>
     */
    public function readOnlyProblems(BwlScript $script): array
    {
        $verbs = Bwl::verbs();
        $allowed = array_keys(array_filter($verbs, fn ($v) => ($v['read_only'] ?? false) === true));
        $problems = [];
        foreach ($script->steps as $step) {
            if (($verbs[$step->verb]['read_only'] ?? false) !== true) {
                $problems[] = new BwlProblem($step->line, "\"{$step->verb}\" can change something, so it cannot be used to read a page. Use only: ".implode(', ', $allowed).'.');
            }
        }

        return $problems;
    }

    /** The audiences a help entry is written for (v0.51.0, expect knowledge for=). */
    public const AUDIENCES = ['client', 'consultant', 'employer', 'admin', 'guest'];

    /**
     * What the v0.51.0 checks need beyond their form: a payment's figures, a help entry's audience, a money amount.
     *
     * @param  list<BwlProblem>  $problems
     */
    private function expectProblems(BwlStep $step, array &$problems): void
    {
        $a = $step->args;
        $money = '/^-?[A-Z]{0,3}\$?\s?-?\d{1,3}(,?\d{3})*(\.\d{1,2})?(\s?[A-Z]{3})?$/';
        switch ($a['what'] ?? '') {
            case 'paid':
                $p = (array) ($a['params'] ?? []);
                if (empty($p['case'])) {
                    $problems[] = new BwlProblem($step->line, 'Say whose payment: expect paid case={case} amount=625.00 ...');
                }
                $figures = array_intersect_key($p, array_flip(['amount', 'professional', 'government', 'discount']));
                if ($figures === []) {
                    $problems[] = new BwlProblem($step->line, 'Say at least one figure: amount=, professional=, government= or discount=.');
                }
                foreach ($figures as $k => $v) {
                    if (preg_match('/^\d+(\.\d{1,2})?$/', (string) $v) !== 1 && ! str_contains((string) $v, '{')) {
                        $problems[] = new BwlProblem($step->line, "{$k}=\"{$v}\" is not an amount: write a plain decimal, {$k}=625.00.");
                    }
                }
                $unknown = array_diff(array_keys($p), ['case', 'amount', 'professional', 'government', 'discount', 'currency']);
                if ($unknown !== []) {
                    $problems[] = new BwlProblem($step->line, '"'.implode('", "', $unknown).'" is not part of expect paid: case, amount, professional, government, discount, currency.');
                }
                break;
            case 'knowledge':
                $for = (string) ($a['params']['for'] ?? '');
                if ($for !== '' && ! in_array($for, self::AUDIENCES, true)) {
                    $problems[] = new BwlProblem($step->line, "\"{$for}\" is not an audience: for=".implode('|', self::AUDIENCES).'.');
                }
                break;
            case 'money':
                $v = (string) ($a['value'] ?? '');
                if (preg_match($money, $v) !== 1 && ! str_contains($v, '{')) {
                    $problems[] = new BwlProblem($step->line, "\"{$v}\" is not an amount: write 625.00, CA\$625.00 or 625 CAD.");
                }
                break;
        }
    }

    /**
     * One call: parse, then analyze. `$story` (v0.55.3) reads it as a flow's story walk: what a person does on a screen
     * must be done on the screen.
     */
    public function check(string $source, array $given = [], string $engine = 'tab', bool $story = false): BwlScript
    {
        return $this->analyze((new BwlParser)->parse($source), $given, $engine, $story);
    }

    /**
     * A flow's story walk (Portify plan flow-tester-passes, owner 2026-12-09: "everything [a person] will encounter via
     * UI (e.g. payment, scheduling, calls, etc) should also be browser steps"). A server shortcut for something a page
     * offers is refused, naming the browser step to use. Server steps that make the starting data, move time or play
     * the outside world stay: no person in the story does those on a page.
     *
     * @return list<BwlProblem>
     */
    private function storyProblems(BwlScript $script): array
    {
        $problems = [];
        $inScene = false;
        $silent = false;
        foreach ($script->steps as $step) {
            // Before the first scene is the story's setup (v0.55.4): the data a person starts from, paid for or not,
            // is made there, and nobody in the story does it on a page.
            $inScene = $inScene || $step->verb === 'scene';
            // A silent part (silently as <person> ... end silently) is ANOTHER party doing their part off screen
            // (v0.55.5): its calls are theirs, never the viewer's, so they are what a story is for, not a shortcut.
            if ($step->verb === 'silently') {
                $silent = true;
            } elseif ($step->verb === 'end' && ($step->args['what'] ?? '') === 'silently') {
                $silent = false;
            }
            if (! $inScene || $silent) {
                continue;
            }
            $why = match (true) {
                $step->verb === 'server' && ($step->args['op'] ?? '') === 'pay' => 'pay on the test checkout: goto it, click radio "Approved" (or another outcome), then click button "Pay now"',
                $step->verb === 'server' && ($step->args['op'] ?? '') === 'reply' => 'reply in the Test inbox: click button "Test inbox", open the email, click button "Reply as <them>", type, then "Send reply"',
                $step->verb === 'server' && ($step->args['op'] ?? '') === 'upload' => 'upload on the page: upload <role> "<name>" = {file}',
                $step->verb === 'call' && strtoupper((string) ($step->args['method'] ?? 'GET')) !== 'GET' => 'press the page\'s own button (goto the page, then click it) so the tester sees what the person sees; another party\'s part goes in a silent part (silently as <them> ... end silently)',
                default => null,
            };
            if ($why !== null) {
                $problems[] = new BwlProblem($step->line, 'A story shows what a person does on a screen: '.$why.'. Inside its scenes, server steps only make data, move time and play the outside world; anything else belongs in the setup before the first scene.');
            }
        }

        return $problems;
    }

    private function namesSomeone(string $who, bool $mayBeAdmins): bool
    {
        return str_contains($who, '@') || preg_match('/^\{[a-z][a-z0-9_]*(?:\.[a-z0-9_]+)*\}$/', $who) === 1 || ($mayBeAdmins && $who === 'admins')
            || preg_match('/^\{[a-z][a-z0-9_]*\}\.('.implode('|', Bwl::PARTIES).')$/', $who) === 1
            // v0.51.0: the party a written loop names (for each role in [client, sponsor] ... as {case}.{role}).
            || preg_match('/^\{[a-z][a-z0-9_]*\}\.\{[a-z][a-z0-9_]*\}$/', $who) === 1;
    }

    /**
     * @param  array<string, mixed>  $args
     * @return list<string> every {name} the step reads
     */
    private function reads(array $args): array
    {
        unset($args['exprs']); // the compiled programs (v0.47.0) are not the walk's words
        $names = [];
        array_walk_recursive($args, function ($v) use (&$names) {
            if (! is_string($v)) {
                return;
            }
            // An expression reads saved names without braces; its own `${...}` is not a {name} read.
            $names = [...$names, ...$this->expressionReads($v)];
            foreach (Bwl::expressions($v) as [$whole]) {
                $v = str_replace($whole, '', $v);
            }
            if (preg_match_all(Bwl::READ, $v, $m)) {
                array_push($names, ...$m[1]);
            }
        });

        return array_values(array_unique($names));
    }

    /**
     * The saved names every `{= expr }` in a value reads (v0.47.0). One that does not compile was already refused by
     * the parser, so it reads nothing here.
     *
     * @return list<string>
     */
    private function expressionReads(string $value): array
    {
        $names = [];
        foreach (Bwl::expressions($value) as [, $inner]) {
            try {
                array_push($names, ...\Shirahcan\Pml\Psl\Expression::names(\Shirahcan\Pml\Psl\Expression::compile($inner)));
            } catch (\Shirahcan\Pml\Psl\PslException) {
            }
        }

        return $names;
    }

    /**
     * The loop items an expression in this step reads: a loop's item is written into its lines as text, so an
     * expression cannot read it by name (v0.47.0).
     *
     * @param  array<string, mixed>  $args
     * @param  list<array{item: string, line: int}>  $loops
     * @return list<string>
     */
    private function loopItemsInExpressions(array $args, array $loops): array
    {
        unset($args['exprs']);
        $read = [];
        array_walk_recursive($args, function ($v) use (&$read) {
            if (is_string($v)) {
                $read = [...$read, ...$this->expressionReads($v)];
            }
        });

        return array_values(array_intersect(array_column($loops, 'item'), $read));
    }
}
