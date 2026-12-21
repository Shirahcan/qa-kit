<?php

namespace Shirahcan\QaKit\Bwl;

/**
 * A tester's checklist for a walk they run themselves (owner 2026-12-07: "each checklist item has a jump to CTA that
 * will help to take the tester to the right surface"). Built from the walk's OWN steps after its setup, because only
 * the walk knows who does each part and on which page; a check's "What to do" words carry neither.
 *
 * A new item starts wherever the walk changes person (`as`) or page (`goto`). Each item holds the person's reference as
 * the walk wrote it (`{client}`, `{case}.consultant`, an email, `guest`), the page path (with its `{names}`), and its
 * lines in plain words: what to DO (with the value to type and the field it goes in, for Copy and Use) and what to SEE,
 * plus a NOTE only for a wait. What the automated walk does behind the scenes is left out. Names are filled by the
 * product when the card is shown,
 * because the setup has not made them yet when the run starts.
 *
 * Steps are parsed walk steps ({@see BwlParser}): `{verb, args, raw}`.
 */
class GuidedChecklist
{
    /** Steps that only set up or read: nothing for a tester to do or see. */
    // v0.66.0: `highlight` and `while` point at things for a watcher; a tester doing the steps by hand needs neither.
    private const QUIET = ['save', 'look', 'watch', 'console', 'say', 'scenario', 'show', 'for', 'end', 'highlight', 'while'];

    /** `server make` operations that make a person (a test user the tester can switch to). */
    private const PERSON_MAKES = ['user', 'create_test_person', 'person', 'consultant', 'employer', 'admin', 'partner'];

    /**
     * @param  list<array<string, mixed>>  $steps  the whole walk, parsed
     * @param  int  $setupCount  how many leading steps the setup ran
     * @return array{items: list<array{person: ?string, path: ?string, lines: list<array<string, mixed>>}>, people: list<string>}
     */
    public static function build(array $steps, int $setupCount): array
    {
        $people = [];
        $person = null;
        $path = null;
        foreach (array_values($steps) as $i => $step) {
            if (($step['verb'] ?? null) === 'as') {
                $ref = (string) ($step['args']['person'] ?? '');
                if ($ref !== '' && ! in_array($ref, $people, true)) {
                    $people[] = $ref;
                }
                if ($i < $setupCount) {
                    $person = $ref;
                }
            }
            if (($step['verb'] ?? null) === 'goto' && $i < $setupCount) {
                $path = (string) ($step['args']['path'] ?? '');
            }
            // A person the walk MAKES is someone the tester may need to be (owner 2026-12-10: "the client isn't available
            // as a user to switch to"), even when the walk itself never acts as them.
            $mp = (array) ($step['args']['params'] ?? []);
            if (($step['verb'] ?? null) === 'server' && ($step['args']['op'] ?? null) === 'make'
                && in_array($mp['operation'] ?? null, self::PERSON_MAKES, true) && isset($mp['as'])) {
                $ref = '{'.$mp['as'].'}';
                if (! in_array($ref, $people, true)) {
                    $people[] = $ref;
                }
            }
            // A person told by a notification is someone the tester must be able to jump to (2026-12-08).
            $told = self::notified($step);
            if ($told !== null && $i >= $setupCount && ! in_array($told, $people, true)) {
                $people[] = $told;
            }
        }

        $items = [];
        $saves = [];
        // v0.55.0 (flows): every item carries the scene it belongs to, and a hand-over carries its line for the card.
        $scene = null;
        $current = ['person' => $person, 'path' => $path, 'lines' => [], 'scene' => null];
        foreach (array_slice(array_values($steps), $setupCount) as $step) {
            $verb = (string) ($step['verb'] ?? '');
            if ($verb === 'scene') {
                if ($current['lines'] !== []) {
                    $items[] = $current;
                }
                $scene = ['id' => (string) ($step['args']['id'] ?? ''), 'title' => (string) ($step['args']['title'] ?? '')];
                $current = ['person' => $current['person'], 'path' => $current['path'], 'lines' => [], 'scene' => $scene];

                continue;
            }
            if ($verb === 'as') {
                if ($current['lines'] !== []) {
                    $items[] = $current;
                }
                // A new person starts on their own home page until the walk opens one.
                $current = ['person' => (string) ($step['args']['person'] ?? ''), 'path' => null, 'lines' => [], 'scene' => $scene]
                    + (isset($step['args']['line']) ? ['handover' => (string) $step['args']['line']] : []);

                continue;
            }
            if ($verb === 'goto') {
                if ($current['lines'] !== []) {
                    $items[] = $current;
                    $current = ['person' => $current['person'], 'path' => null, 'lines' => [], 'scene' => $scene];
                }
                $current['path'] = (string) ($step['args']['path'] ?? '');

                continue;
            }
            /*
             * A NOTIFICATION IS SEEN BY THE PERSON TOLD, NOT BY WHOEVER THE WALK IS (2026-12-08, a tester on
             * porter-flags-a-payment-outside-portify: "No way to check if admins sees it"). The automated walk reads the
             * notification from the server; a tester has to be that person and open their bell. So it is an item of its
             * own, for that person, and the walk goes back to whoever it was afterwards.
             */
            $told = self::notified($step);
            if ($told !== null && $told !== $current['person']) {
                if ($current['lines'] !== []) {
                    $items[] = $current;
                }
                $items[] = ['person' => $told, 'path' => null, 'lines' => [self::notification((array) ($step['args'] ?? []))], 'scene' => $scene];
                $current = ['person' => $current['person'], 'path' => $current['path'], 'lines' => [], 'scene' => $scene];

                continue;
            }
            /*
             * WHAT NO TESTER CAN DO, THE SERVER DOES FOR THEM (owner 2026-12-10: "steps that require clock fast-forwards
             * [must] be doable by the tester ... when a checklist is marked as done, all subsequent steps that can't be
             * reasonably done by the tester is executed (with proper feedback)"). A stretch of server-only steps (a clock
             * move, a simulated event, a record check such as "the client was notified") is ONE item of kind `server`,
             * carrying its lines as written for the product to run, and each in words for the card. A plain `save`
             * the server can hold rides along with the next server item; one nothing server-side follows is dropped.
             */
            // v0.60.0: a conditional reads, for a tester, as "Only if ...:" and "Otherwise:" before its steps.
            if ($verb === 'if' || $verb === 'else') {
                if (($current['kind'] ?? null) === 'server') {
                    $items[] = $current;
                    $current = ['person' => $current['person'], 'path' => $current['path'], 'lines' => [], 'scene' => $scene];
                }
                $current['lines'][] = $verb === 'else' ? self::note('Otherwise, do these instead:') : self::condition((array) ($step['args'] ?? []));

                continue;
            }
            /*
             * A BLOCK'S CLOSE IS NOT THE SERVER'S TO RUN (2026-12-21, two testers on onboarding.firm: "That could not go
             * through yet: the walk's server steps here cannot be read: end if with no if before it"). `end` is a server
             * verb in verbs.json, so `end if` fell into forTheServer() and became a lone "The platform does this" item
             * whose script was just `end if`. The tester's card already reads the branches as words; the close is
             * nothing to do. Only `end silently` stays, because it closes a server-side person switch.
             */
            if ($verb === 'end' && ($step['args']['what'] ?? null) !== 'silently') {
                if (($current['kind'] ?? null) === 'server') {
                    $items[] = $current;
                    $current = ['person' => $current['person'], 'path' => $current['path'], 'lines' => [], 'scene' => $scene];
                }

                continue;
            }
            /*
             * A REQUEST THE WALK SENDS IS THE SERVER'S TO SEND (owner 2026-12-17: "Server steps are supposed to auto-run
             * on manual walks"). A `call` is an API request with no page behind it (a guest accepting an invitation, an
             * upload by route), so a tester shown "Do 'accept' on this page" is stuck. It runs in a server item, as the
             * person the walk is acting as there, and the `expect request` / `expect response` that check it ride along,
             * so they read the server's request rather than the tab's network (where none was made).
             */
            if (in_array(($step['args']['what'] ?? null), ['request', 'response'], true) && $verb === 'expect'
                && ($current['kind'] ?? null) === 'server' && ! empty($current['called'])) {
                $current['raws'][] = (string) ($step['raw'] ?? '');
                $current['lines'][] = self::serverLine($step);

                continue;
            }
            if (self::forTheServer($step)) {
                if (($current['kind'] ?? null) !== 'server') {
                    if ($current['lines'] !== []) {
                        $items[] = $current;
                    }
                    $current = ['kind' => 'server', 'person' => $current['person'], 'path' => $current['path'], 'lines' => [],
                        'raws' => $saves, 'scene' => $scene];
                    $saves = [];
                }
                if ($verb === 'call' && empty($current['called'])) {
                    // Who sends it: the person the tester is at this point (the server item restores the tab's person after).
                    $who = trim((string) ($current['person'] ?? ''));
                    if ($who !== '') {
                        $current['raws'][] = 'as '.$who;
                    }
                    $current['called'] = true;
                }
                $current['raws'][] = (string) ($step['raw'] ?? '');
                $current['lines'][] = self::serverLine($step);

                continue;
            }
            /*
             * A CODE THE TESTER IS ABOUT TO TYPE IS READ WHERE IT STANDS (2026-12-17, Lanre, byo-consultant-signs-up): a
             * `save x = "code: <address>"` rode along with the NEXT server item, which came after the page lines that type
             * {x}, so the tester had no code to type, and the late read then failed the whole part. It is its own server
             * item, in place, with a line on the card.
             */
            if ($verb === 'save' && str_starts_with((string) ($step['args']['value'] ?? ''), 'code:')) {
                if ($current['lines'] !== []) {
                    $items[] = $current;
                }
                $items[] = ['kind' => 'server', 'person' => $current['person'], 'path' => $current['path'], 'raws' => [...$saves, (string) ($step['raw'] ?? '')],
                    'lines' => [['kind' => 'server', 'text' => 'Read the code sent to '.trim(substr((string) $step['args']['value'], 5)).' (you type it next)']], 'scene' => $scene];
                $saves = [];
                $current = ['person' => $current['person'], 'path' => $current['path'], 'lines' => [], 'scene' => $scene];

                continue;
            }
            if (($verb === 'save') && self::serverCanSave($step)) {
                if (($current['kind'] ?? null) === 'server') {
                    $current['raws'][] = (string) ($step['raw'] ?? '');
                } else {
                    $saves[] = (string) ($step['raw'] ?? '');
                }

                continue;
            }
            if (($current['kind'] ?? null) === 'server') {
                $items[] = $current;
                $current = ['person' => $current['person'], 'path' => $current['path'], 'lines' => [], 'scene' => $scene];
            }
            $line = self::line($step);
            if ($line !== null) {
                $current['lines'][] = self::onScreens($line, $step);
            }
        }
        if ($current['lines'] !== []) {
            $items[] = $current;
        }

        return ['items' => $items, 'people' => $people];
    }

    /** A step only the server can take for a tester: an `engine: server` step that is not a notification someone sees. */
    private static function forTheServer(array $step): bool
    {
        // A `call` is an API request no page offers: the server sends it for the tester (owner 2026-12-17).
        if (($step['verb'] ?? null) === 'call') {
            return true;
        }
        if (($step['engine'] ?? null) !== 'server' || self::notified($step) !== null) {
            return false;
        }
        // `expect notification to=admins` (nobody in particular) is a server check too; to a person it is their item.
        return true;
    }

    /** A `save` the server can make by itself: not a value read off the page, an amount on it, or the last call's answer. */
    private static function serverCanSave(array $step): bool
    {
        $a = (array) ($step['args'] ?? []);
        $value = (string) ($a['value'] ?? '');

        return ! isset($a['amount']) && ! str_starts_with($value, 'path:') && ! str_starts_with($value, 'response:');
    }

    /** A server step in words, for the card: what the server does for the tester. */
    private static function serverLine(array $step): array
    {
        $verb = (string) ($step['verb'] ?? '');
        $a = (array) ($step['args'] ?? []);
        $p = (array) ($a['params'] ?? []);
        $words = fn (string $s) => str_replace(['_', '-'], ' ', $s);
        $not = ! empty($a['negated']);
        $text = match (true) {
            $verb === 'server' => match ((string) ($a['op'] ?? '')) {
                'clock' => isset($p['to']) ? "Move the test\u{2019}s clock forward to {$p['to']}" : "Move the test\u{2019}s clock forward ".($p['by'] ?? ''),
                'simulate' => "Simulate \u{201C}".$words((string) ($p['event'] ?? $p['what'] ?? 'the event'))."\u{201D}",
                'pay' => 'Make the test payment'.(isset($p['what']) ? " (\u{201C}".$words((string) $p['what'])."\u{201D})" : ''),
                'run' => "Run the scheduled task \u{201C}".($p['command'] ?? '')."\u{201D} now",
                'shift_dates' => "Move the case\u{2019}s dates",
                'make' => 'Make test data: '.$words((string) ($p['operation'] ?? 'a record')),
                'fetch' => 'Look up the '.$words((string) ($p['resource'] ?? 'record')),
                'advance' => 'Move the '.$words((string) ($p['what'] ?? 'record'))." forward to \u{201C}".$words((string) ($p['to'] ?? ''))."\u{201D}",
                'upload' => 'Upload a test file for someone else in the test',
                'phone' => 'Reply from the test phone',
                'reply' => 'Reply to the email from the Test inbox',
                default => "Do \u{201C}".$words((string) ($a['op'] ?? ''))."\u{201D} on the server",
            },
            $verb === 'expect' && ($a['what'] ?? '') === 'fetch' => ($not ? 'Check there is no ' : 'Check there is a ')
                .$words((string) ($a['name'] ?? 'record')).(isset($p['count']) && ! $not ? ' (exactly '.$p['count'].')' : ''),
            $verb === 'expect' && ($a['what'] ?? '') === 'email' => ($not ? 'Check no email was sent' : 'Check an email was sent')
                .(isset($p['template']) ? " (\u{201C}".$words((string) $p['template'])."\u{201D})" : '').(isset($p['to']) ? ' to '.$p['to'] : ''),
            $verb === 'expect' && ($a['what'] ?? '') === 'notification' => ($not ? 'Check no admin was notified' : 'Check every admin was notified')
                .(isset($p['event']) ? " about \u{201C}{$p['event']}\u{201D}" : ''),
            $verb === 'expect' && ($a['what'] ?? '') === 'paid' => $not ? 'Check the payment did not go through' : 'Check the payment went through',
            $verb === 'call' => 'Send the request '.strtoupper((string) ($a['method'] ?? '')).' '.(string) ($a['path'] ?? '')
                .' (what the page would send)',
            $verb === 'expect' && ($a['what'] ?? '') === 'request' => 'Check that request answered '.(string) ($a['status'] ?? ''),
            $verb === 'expect' && ($a['what'] ?? '') === 'response' => 'Check what it answered: '.(string) ($a['path'] ?? ''),
            $verb === 'expect' => 'Check: '.$words((string) ($a['what'] ?? '')),
            default => "Do \u{201C}{$verb}\u{201D} on the server",
        };

        return ['kind' => 'server', 'text' => $text];
    }

    /** What each screen size is called on a tester's card. */
    private const SCREENS = ['xs' => 'phones', 'sm' => 'large phones', 'md' => 'tablets', 'lg' => 'laptops', 'xl' => 'large desktop screens'];

    /**
     * A step taken only on some screen sizes (`[on xs,sm]`, v0.54.0) says so on the card (owner 2026-12-08: "should
     * properly state the viewport target e.g. on phones/mobile: do ...; on laptop/desktop: ..."): its words start "On
     * phones:", and the sizes ride along for the card to show.
     *
     * @param  array<string, mixed>  $line
     * @param  array<string, mixed>  $step
     * @return array<string, mixed>
     */
    private static function onScreens(array $line, array $step): array
    {
        $sizes = array_values(array_intersect(array_keys(BwlParser::VIEWPORTS), (array) ($step['args']['viewports'] ?? [])));
        if ($sizes === []) {
            return $line;
        }
        $words = self::screens($sizes);
        $text = (string) ($line['text'] ?? '');

        return ['text' => 'On '.$words.': '.($text === '' ? $text : mb_strtolower(mb_substr($text, 0, 1)).mb_substr($text, 1))]
            + ['viewports' => $sizes, 'screens' => $words] + $line;
    }

    /** ["xs","sm"] as "phones", ["lg","xl"] as "laptops and desktops", otherwise each size's own name. */
    public static function screens(array $sizes): string
    {
        $set = array_values(array_intersect(array_keys(BwlParser::VIEWPORTS), $sizes));
        $names = [];
        if (array_intersect(['xs', 'sm'], $set) === ['xs', 'sm']) {
            $names[] = 'phones';
            $set = array_values(array_diff($set, ['xs', 'sm']));
        }
        $wide = array_values(array_intersect(['lg', 'xl'], $set)) === ['lg', 'xl'];
        foreach ($set as $s) {
            if ($wide && in_array($s, ['lg', 'xl'], true)) {
                continue;
            }
            $names[] = self::SCREENS[$s];
        }
        if ($wide) {
            $names[] = 'laptops and desktops';
        }
        $last = array_pop($names);

        return $names === [] ? (string) $last : implode(', ', $names).' and '.$last;
    }

    /** "test:bank-statement" as "test bank statement". */
    public static function fileLabel(string $document): string
    {
        // A made file ({pp}) is named by the runtime once it exists; until then it is the file the walk made.
        if (preg_match('/^\{([a-z][a-z0-9_]*)\}$/', $document, $m)) {
            return 'test file made as '.$m[1];
        }

        return 'test '.str_replace('-', ' ', str_starts_with($document, 'test:') ? substr($document, 5) : $document);
    }

    /** One step in plain words, or null when there is nothing for the tester in it. */
    private static function line(array $step): ?array
    {
        $verb = (string) ($step['verb'] ?? '');
        $a = (array) ($step['args'] ?? []);
        $target = self::target($a['target'] ?? null);
        $name = $target[1] ?? '';
        $value = (string) ($a['value'] ?? '');

        return match (true) {
            // v0.51.0: a money figure is read off the page, so the tester notes it.
            $verb === 'save' && isset($a['amount']) => self::note("Note the amount beside \u{201C}{$a['amount']}\u{201D}"),
            in_array($verb, self::QUIET, true) => null,
            $verb === 'click' && ! empty($a['twice']) => self::do(self::press($target).' twice, quickly', $target),
            $verb === 'click' && ! empty($a['double']) => self::do("Double-click \u{201C}{$name}\u{201D}", $target),
            $verb === 'click' => self::do(self::press($target), $target),
            $verb === 'type' && ! empty($a['slowly']) => self::do("Type \u{201C}{$value}\u{201D} in \u{201C}{$name}\u{201D}, one key at a time", $target, $value),
            $verb === 'back' => self::do("Press the browser\u{2019}s Back button", null),
            $verb === 'chaos' => self::do('Fidget: scroll up and down, press Escape and Tab a few times (click nothing)', null),
            $verb === 'network' => self::do(match ($a['mode'] ?? '') {
                'offline' => 'Go offline: DevTools (F12), Network, set throttling to Offline',
                'normal' => 'Back online: DevTools (F12), Network, set throttling to No throttling',
                default => 'Slow the connection: DevTools (F12), Network, set throttling to Slow 4G',
            }, null),
            $verb === 'check' => self::do("Tick \u{201C}{$name}\u{201D}", $target),
            $verb === 'uncheck' => self::do("Untick \u{201C}{$name}\u{201D}", $target),
            $verb === 'sign' => self::do("Sign in \u{201C}{$name}\u{201D}", $target),
            $verb === 'type' => self::do("Type \u{201C}{$value}\u{201D} in \u{201C}{$name}\u{201D}", $target, $value),
            $verb === 'choose' => self::do("Choose \u{201C}{$value}\u{201D} in \u{201C}{$name}\u{201D}", $target, $value),
            $verb === 'upload' => self::do('Upload the '.self::fileLabel((string) ($a['document'] ?? '')).($name !== '' ? " in \u{201C}{$name}\u{201D}" : '').' (from Files for this test)', $target)
                + ['document' => (string) ($a['document'] ?? '')],
            $verb === 'drag' => self::do("Drag \u{201C}{$name}\u{201D} to \u{201C}".(self::target($a['to'] ?? null)[1] ?? '')."\u{201D}", $target),
            $verb === 'press' => self::do('Press the '.($a['key'] ?? '').' key', null),
            $verb === 'reload' => self::do('Reload the page', null),
            // v0.55.0 (flows): the person asks the assistant in its own panel.
            $verb === 'ask' => self::do("Open Porter and ask: \u{201C}".($a['question'] ?? '')."\u{201D}", null),
            $verb === 'wait_for' => isset($a['delay_ms'])
                ? self::note('Wait about '.max(1, (int) round(((int) $a['delay_ms']) / 1000)).' seconds ('.($a['because'] ?? '').')')
                : ($target !== null
                    ? self::see("\u{201C}{$name}\u{201D} appears".(isset($a['within_ms']) ? ' (it can take up to '.self::howLong((int) $a['within_ms']).')' : ''), $target)
                    : self::note('Wait for the page to update')),
            $verb === 'expect' => self::expect($a),
            // The automated walk calls the server here; the tester does the same thing from the page, named by its action.
            $verb === 'call' => self::do(self::action((string) ($a['path'] ?? '')), null),
            // What the automated walk does behind the scenes (server data, reads, someone else's background act, anything
            // unknown) is nothing a tester does or sees (owner 2026-12-07: "notes about automated walks that don't seem
            // helpful"; they also filled the card with ids and unfilled {names}).
            default => null,
        };
    }

    private static function expect(array $a): ?array
    {
        $what = (string) ($a['what'] ?? '');
        // What the page sent and what the server stored are the automated walk's own evidence; the tester's version of
        // them is the check's "What you should see" list, already on the card.
        if (in_array($what, ['request', 'response', 'fetch', 'paid', 'contained', 'knowledge'], true)) {
            return null;
        }
        $not = ! empty($a['negated']);
        $in = isset($a['within']) ? " in \u{201C}{$a['within']}\u{201D}" : '';
        $target = self::target($a['target'] ?? null);
        $name = $target[1] ?? '';
        $words = (string) ($a['words'] ?? '');

        return match ($what) {
            'text' => self::see(($not ? 'You should NOT see ' : 'You should see ')."\u{201C}{$words}\u{201D}{$in}", null),
            'toast' => self::see(($not ? 'No message pops up saying ' : 'A message pops up: ')."\u{201C}{$words}\u{201D}", null),
            'visible' => self::see("\u{201C}{$name}\u{201D} ".($not ? 'is not shown' : 'is shown').$in, $target),
            'disabled' => self::see("\u{201C}{$name}\u{201D} ".($not ? 'can be pressed' : 'cannot be pressed'), $target),
            'enabled' => self::see("\u{201C}{$name}\u{201D} ".($not ? 'cannot be pressed' : 'can be pressed'), $target),
            'field' => self::see("\u{201C}{$name}\u{201D} ".($not ? 'does not show ' : 'shows ')."\u{201C}".($a['value'] ?? '')."\u{201D}", $target),
            'link_to' => self::see(($not ? 'There is no link to ' : 'There is a link to ')."\u{201C}".($a['href'] ?? '')."\u{201D}{$in}", null),
            'console_errors' => self::see($not ? 'No errors in the browser console (F12, Console)' : 'The browser console shows an error', null),
            'says' => self::see(($not ? 'The content does NOT convey: ' : 'The content conveys: ')."\u{201C}".($a['claim'] ?? '')."\u{201D}", null),
            // v0.51.0
            'money' => self::see("\u{201C}".($a['label'] ?? '')."\u{201D} ".($not ? 'does not show ' : 'shows ')."\u{201C}".($a['value'] ?? '')."\u{201D}{$in}", null),
            'reachable' => self::see($not ? "You cannot scroll to \u{201C}{$name}\u{201D}{$in}" : "You can scroll to \u{201C}{$name}\u{201D}{$in} and press it (try a short window)", $target),
            'focus' => self::see("The cursor is ".($not ? 'not ' : '')."in \u{201C}{$name}\u{201D}", $target),
            'count' => self::see(($not ? 'Not exactly ' : 'Exactly ').($a['count'] ?? '').' '.($a['role'] ?? '').(isset($a['name']) ? " \u{201C}{$a['name']}\u{201D}" : '')."{$in}", null),
            'order' => self::see("\u{201C}".($a['first'] ?? '')."\u{201D} comes ".($not ? 'after' : 'before')." \u{201C}".($a['second'] ?? '')."\u{201D}{$in}", null),
            'page_healthy' => self::see($not ? 'The page shows an error' : 'No error screen, and no errors in the browser console (F12, Console)', null),
            'stable' => self::see($not ? 'The page jumps as it loads' : 'Nothing jumps or moves under your cursor', null),
            'loading' => self::see($not ? 'The page shows nothing while it loads' : 'While it loads, the page shows it is loading (a placeholder or a loading bar), never a blank', null),
            'quick' => self::see(($not ? 'Something takes longer than ' : 'Everything answers within ').($a['seconds'] ?? '').' seconds', null),
            'first_person' => self::see($not ? 'The assistant names itself ("Porter will ...")' : 'The assistant says "I", never "Porter will ..."', null),
            // 2026-12-08: was dropped, so a tester never saw that a notification was expected at all.
            'notification' => self::notification($a),
            'a11y' => self::see($not ? 'Something has no label' : 'Every button, link, image and field has a name or label', null),
            default => null,
        };
    }

    /**
     * An `if` for a tester (v0.60.0): "Only if <what the check would say you see>, do these:". A check only the
     * automated walk can make (a stored record, a request) reads as "Only if the test finds it so".
     */
    private static function condition(array $a): array
    {
        $seen = self::expect($a);
        $words = $seen === null
            ? 'the test finds it so'
            : mb_strtolower(mb_substr((string) $seen['text'], 0, 1)).mb_substr((string) $seen['text'], 1);
        $words = (string) preg_replace(['/^you should not see /i', '/^you should see /'], ['you do not see ', 'you see '], $words);

        return self::note("Only if {$words}, do these:");
    }

    /**
     * A server call as the page action a tester takes instead: its last plain path word, as words.
     * "/api/v1/messaging/attachments/{att}/add-to-checklist" reads "Do “add to checklist” on this page".
     */
    private static function action(string $path): string
    {
        $words = array_values(array_filter(
            explode('/', explode('?', $path)[0]),
            fn (string $s) => $s !== '' && ! str_contains($s, '{') && ! preg_match('/^(api|v\d+)$/', $s) && ! preg_match('/^[0-9a-f-]{8,}$/i', $s),
        ));
        $last = $words === [] ? 'the same action' : str_replace(['-', '_'], ' ', (string) end($words));

        return "Do \u{201C}{$last}\u{201D} on this page";
    }

    private static function press(?array $target): string
    {
        [$role, $name] = $target ?? ['', ''];

        return match ($role) {
            'link' => "Open the link \u{201C}{$name}\u{201D}",
            'tab' => "Open the tab \u{201C}{$name}\u{201D}",
            'menuitem', 'option' => "Choose \u{201C}{$name}\u{201D} in the menu",
            'button' => "Press \u{201C}{$name}\u{201D}",
            default => "Click \u{201C}{$name}\u{201D}",
        };
    }

    /** @return array{0: string, 1: string}|null */
    private static function target(mixed $t): ?array
    {
        return is_array($t) && count($t) === 2 ? [(string) $t[0], (string) $t[1]] : null;
    }

    private static function do(string $text, ?array $target, ?string $value = null): array
    {
        return array_filter(['kind' => 'do', 'text' => $text, 'target' => $target, 'value' => $value], fn ($v) => $v !== null);
    }

    /**
     * The person an `expect notification to=<person>` names, or null. `to=admins` names nobody in particular: a walk
     * that wants a tester to see it makes its own test admin and names them (`to={admin}`).
     */
    private static function notified(array $step): ?string
    {
        if (($step['verb'] ?? null) !== 'expect' || (($step['args']['what'] ?? null) !== 'notification')) {
            return null;
        }
        $to = trim((string) ($step['args']['params']['to'] ?? ''));

        return $to === '' || $to === 'admins' ? null : $to;
    }

    /** What the person told should find in their notifications (the bell). */
    private static function notification(array $a): array
    {
        $event = (string) ($a['params']['event'] ?? '');
        $not = ! empty($a['negated']);
        $what = $event !== '' ? "\u{201C}{$event}\u{201D}" : 'this';
        if (trim((string) ($a['params']['to'] ?? '')) === 'admins') {
            return self::see($not
                ? "No admin gets a notification about {$what}"
                : "Every admin gets a notification about {$what} (as an admin, open the bell)", null);
        }

        return self::see($not
            ? "Open the bell (Notifications): there is NO notification about {$what}"
            : "Open the bell (Notifications): a notification about {$what} is there", null);
    }

    private static function see(string $text, ?array $target): array
    {
        return array_filter(['kind' => 'see', 'text' => $text, 'target' => $target], fn ($v) => $v !== null);
    }

    private static function note(string $text): array
    {
        return ['kind' => 'note', 'text' => $text];
    }

    /** A wait's bound in words: "90 seconds", "2 minutes". */
    private static function howLong(int $ms): string
    {
        $s = max(1, (int) round($ms / 1000));

        return $s % 60 === 0 ? ($s / 60).' minute'.($s === 60 ? '' : 's') : $s.' seconds';
    }
}
