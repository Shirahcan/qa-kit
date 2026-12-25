<?php

namespace Shirahcan\QaKit\Tests;

use PHPUnit\Framework\TestCase;
use Shirahcan\QaKit\Bwl\Bwl;
use Shirahcan\QaKit\Bwl\BwlAnalyzer;
use Shirahcan\QaKit\Bwl\BwlParser;
use Shirahcan\QaKit\Bwl\BwlSpec;

class BwlLanguageTest extends TestCase
{
    private const WALK = <<<'BWL'
# A marketplace client asks to pay in instalments
server make create_test_case as=case package="study permit"
as maria.client@example.com
goto /client/cases/{case}/journey
click button "Need to pay in instalments? Request a plan"
type textbox "Reason for requesting instalments (optional)" = "Two payments help"
click button "Send request"
expect request POST /journey/instalment-unlock-request -> 200
expect text "under review"
expect not console_errors
expect fetch pending_admin_request case={case} count=1
expect email to=admins template=instalment-unlock-requested-admin
server run instalments:advance case={case}
upload button "Passport" = test:passport
drag row "Bank statement" to region "Approved"
BWL;

    public function test_a_request_check_after_a_server_call_goes_to_the_server_and_after_a_click_to_the_tab(): void
    {
        $script = (new BwlAnalyzer)->check(<<<'BWL'
call POST /api/v1/admin/finance/invoices client_name="Val"
expect request POST /invoices -> 201
goto /admin/finance?tab=invoices
expect request GET /invoices -> 200
click button "Void invoice"
expect text "Void this invoice?"
expect request POST /void -> 200
call POST /api/v1/x a=1
expect fetch void_invoice count=1
expect request POST /x -> 200
BWL);
        $engines = array_column($script->toArray()['steps'], 'engine');

        // Only the server saw the call's request; the page sent the ones after a visit or a click.
        $this->assertSame(['server', 'server', 'both', 'both', 'tab', 'tab', 'both', 'server', 'server', 'server'], $engines);
    }

    /** Owner 2026-12-05: every walk-language form is TAUGHT; `as guest` was accepted but never in the spec. */
    public function test_the_spec_teaches_as_guest(): void
    {
        $spec = BwlSpec::text();
        $this->assertStringContainsString('as guest', $spec);
        $this->assertStringContainsString('signed-out visitor', $spec);
        $this->assertTrue((new BwlAnalyzer)->check("as guest\ngoto /register\nexpect text \"Create\"", [])->ok());
    }

    /**
     * Portify 2026-12-05: a walk could not type the placeholder an admin types ("Police Clearance - {country}"): every
     * {word} was read as a saved value and refused. `\{` and `\}` are literal braces, kept through parsing, never read,
     * and turned into braces by Bwl::fill() at the last moment; the spec says so, so Porter's writer knows it.
     */
    public function test_an_escaped_brace_is_typed_literally_and_never_read_as_a_saved_value(): void
    {
        $walk = "server make create_test_case package=\"study permit\" as=case\n"
            ."call PUT /api/v1/admin/rules/{case} title=\"Police Clearance - \\{country\\}\" note=\"for {case}\"";
        $script = (new BwlAnalyzer)->check($walk);

        $this->assertTrue($script->ok(), json_encode($script->toArray()['problems']));
        $args = $script->toArray()['steps'][1]['args'];
        $this->assertSame('Police Clearance - \{country\}', $args['body']['title']);
        $this->assertSame('Police Clearance - {country}', Bwl::fill($args['body']['title'], ['country' => 'WRONG']));
        $this->assertSame('for C-1', Bwl::fill($args['body']['note'], ['case' => 'C-1']));
        // An unescaped name nobody saved is still refused.
        $this->assertFalse((new BwlAnalyzer)->check('call PUT /x title="{nothing}"')->ok());
        $this->assertStringContainsString('\{ and \}', BwlSpec::text());
    }

    public function test_a_walk_reads_into_steps_with_their_engines(): void
    {
        $script = (new BwlAnalyzer)->check(self::WALK);

        $this->assertTrue($script->ok(), json_encode($script->toArray()['problems']));
        $steps = $script->toArray()['steps'];
        $this->assertCount(14, $steps);
        $this->assertSame(['op' => 'make', 'params' => ['operation' => 'create_test_case', 'as' => 'case', 'package' => 'study permit']], $steps[0]['args']);
        $this->assertSame('server', $steps[0]['engine']);
        $this->assertSame(['button', 'Need to pay in instalments? Request a plan'], $steps[3]['args']['target']);
        $this->assertSame('Two payments help', $steps[4]['args']['value']);
        $this->assertSame(['what' => 'request', 'method' => 'POST', 'path' => '/journey/instalment-unlock-request', 'status' => 200], $steps[6]['args']);
        $this->assertSame('tab', $steps[7]['engine']);
        $this->assertSame(['what' => 'console_errors', 'negated' => true], $steps[8]['args']);
        $this->assertSame(['what' => 'fetch', 'name' => 'pending_admin_request', 'params' => ['case' => '{case}', 'count' => '1']], $steps[9]['args']);
        $this->assertSame('server', $steps[9]['engine']);
        $this->assertSame(['command' => 'instalments:advance', 'case' => '{case}'], $steps[11]['args']['params']);
        $this->assertSame(['row', 'Bank statement'], $steps[13]['args']['target']);
        $this->assertSame(['region', 'Approved'], $steps[13]['args']['to']);
    }

    public function test_words_can_be_looked_for_inside_one_banner(): void
    {
        // 2026-12-01: "this client is no longer in the waiting banner" while other clients still wait.
        $script = (new BwlAnalyzer)->check("expect text \"Ana Marketplace\" in \"waiting on a payment-plan decision\"
expect not text \"Ana Marketplace\" in \"waiting on a payment-plan decision\"
expect text \"Approved\"");

        $this->assertTrue($script->ok(), json_encode($script->toArray()['problems']));
        $steps = $script->toArray()['steps'];
        $this->assertSame(['what' => 'text', 'words' => 'Ana Marketplace', 'within' => 'waiting on a payment-plan decision'], $steps[0]['args']);
        $this->assertSame(['what' => 'text', 'negated' => true, 'words' => 'Ana Marketplace', 'within' => 'waiting on a payment-plan decision'], $steps[1]['args']);
        $this->assertSame(['what' => 'text', 'words' => 'Approved'], $steps[2]['args']);
        $this->assertFalse((new BwlAnalyzer)->check('expect text "Ana" in')->ok(), 'in needs the words of the banner.');
    }

    public function test_one_entry_of_a_list_is_found_by_its_own_address(): void
    {
        // The entry's CTA names its own case, so another client, or this client's other case, cannot pass for it.
        $script = (new BwlAnalyzer)->check("expect link_to \"/admin/cases/{case}/instalment-request\" in \"waiting on a payment-plan decision\"\nexpect not link_to \"/admin/cases/{case}/instalment-request\"", ['case']);

        $this->assertTrue($script->ok(), json_encode($script->toArray()['problems']));
        $steps = $script->toArray()['steps'];
        $this->assertSame(['what' => 'link_to', 'href' => '/admin/cases/{case}/instalment-request', 'within' => 'waiting on a payment-plan decision'], $steps[0]['args']);
        $this->assertSame(['what' => 'link_to', 'negated' => true, 'href' => '/admin/cases/{case}/instalment-request'], $steps[1]['args']);
        $this->assertSame('tab', $steps[0]['engine']);
    }

    public function test_a_walk_can_say_a_control_is_not_on_the_page(): void
    {
        // 2026-12-02: visible had no opposite, so "no Mark paid on a paid row" could not be written.
        $script = (new BwlAnalyzer)->check("expect visible button \"Mark paid\"
expect not visible button \"Mark paid\"", []);

        $this->assertTrue($script->ok(), json_encode($script->toArray()['problems']));
        $steps = $script->toArray()['steps'];
        $this->assertSame(['what' => 'visible', 'negated' => true, 'target' => ['button', 'Mark paid']], $steps[1]['args']);
        $this->assertSame('tab', $steps[1]['engine']);
    }

    public function test_a_walk_can_say_a_control_is_switched_off_then_on(): void
    {
        // Owner 2026-12-04: "Decline for good" stays off until the reason is long enough, and a walk could not say so.
        $script = (new BwlAnalyzer)->check("expect disabled button \"Confirm: Decline for good\"
expect enabled button \"Confirm: Decline for good\" in dialog \"Add partner\"", []);

        $this->assertTrue($script->ok(), json_encode($script->toArray()['problems']));
        $steps = $script->toArray()['steps'];
        $this->assertSame(['what' => 'disabled', 'target' => ['button', 'Confirm: Decline for good']], $steps[0]['args']);
        $this->assertSame(['what' => 'enabled', 'target' => ['button', 'Confirm: Decline for good'], 'within_target' => ['dialog', 'Add partner']], $steps[1]['args']);
        $this->assertSame('tab', $steps[0]['engine']);
    }

    public function test_a_check_can_aim_at_one_container_by_its_role_and_name(): void
    {
        // Owner 2026-12-03: "is it possible for expect to target specific elements/containers".
        $script = (new BwlAnalyzer)->check("expect text \"Cara Writes\" in dialog \"Message your consultant\"
expect visible button \"Send\" in dialog \"Message your consultant\"
expect not text \"Cara Writes\" in \"waiting on a payment-plan decision\"", []);

        $this->assertTrue($script->ok(), json_encode($script->toArray()['problems']));
        $steps = $script->toArray()['steps'];
        $this->assertSame(['what' => 'text', 'words' => 'Cara Writes', 'within_target' => ['dialog', 'Message your consultant']], $steps[0]['args']);
        $this->assertSame(['what' => 'visible', 'target' => ['button', 'Send'], 'within_target' => ['dialog', 'Message your consultant']], $steps[1]['args']);
        $this->assertSame(['what' => 'text', 'negated' => true, 'words' => 'Cara Writes', 'within' => 'waiting on a payment-plan decision'], $steps[2]['args'], 'the words form is unchanged');
        $this->assertFalse((new BwlAnalyzer)->check('expect text "Ana" in sidebar "Menu"')->ok(), 'only a known role can be a container.');
    }

    public function test_a_field_of_the_last_answer_is_expected_and_a_row_is_picked_by_its_own_field(): void
    {
        $ok = (new BwlAnalyzer)->check("as {me}
call GET /api/x
expect response data.rows[conversation_id={conv}].late.status = \"late\"", ['conv', 'me'], 'api');
        $this->assertTrue($ok->ok(), json_encode($ok->toArray()['problems']));
        $this->assertSame(['what' => 'response', 'path' => 'data.rows[conversation_id={conv}].late.status', 'value' => 'late'], $ok->toArray()['steps'][2]['args']);
        $this->assertSame('server', $ok->toArray()['steps'][2]['engine']);
        $this->assertFalse((new BwlAnalyzer)->check('expect response data.id', [], 'api')->ok(), 'the value is given');
    }

    public function test_a_walk_moves_its_own_clock_forward(): void
    {
        // Owner 2026-12-03: "a general-purpose fast-forward that naturally triggers the events".
        $ok = (new BwlAnalyzer)->check("server clock case={case} by=3d
server clock case={case} by=36h
server clock case={case} by=2w", ['case'], 'api');
        $this->assertTrue($ok->ok(), json_encode($ok->toArray()['problems']));
        $this->assertSame(['op' => 'clock', 'params' => ['case' => '{case}', 'by' => '3d']], $ok->toArray()['steps'][0]['args']);
        $this->assertSame('server', $ok->toArray()['steps'][0]['engine']);

        // v0.14.0: the case is optional; a replayed command taking --walk is limited to the walk's own records.
        $this->assertTrue((new BwlAnalyzer)->check('server clock by=3d', [], 'api')->ok(), 'no case needed');
        $this->assertFalse((new BwlAnalyzer)->check('server clock case={case} by=-3d', ['case'], 'api')->ok(), 'never back');
        $this->assertFalse((new BwlAnalyzer)->check('server clock case={case} by=9w', ['case'], 'api')->ok(), 'at most 60 days');
        $this->assertFalse((new BwlAnalyzer)->check('server clock case={case} by=3', ['case'], 'api')->ok(), 'a unit is given');
    }

    public function test_dynamic_text_is_checked_for_its_meaning(): void
    {
        // Owner 2026-12-03: assert a Porter answer by what it MEANS, judged by a model on the queue.
        $script = (new BwlAnalyzer)->check("expect says \"the passport copy is still missing\" about \"what is left on my file?\" from response:data.message.content
expect not says \"names the employer's flag\" in region \"Porter\"
expect says \"a short summary of the funds letter\" from saved:note", ['thread']);

        $this->assertTrue($script->ok(), json_encode($script->toArray()['problems']));
        $steps = $script->toArray()['steps'];
        $this->assertSame(['what' => 'says', 'claim' => 'the passport copy is still missing', 'about' => 'what is left on my file?', 'from' => 'response:data.message.content'], $steps[0]['args']);
        $this->assertSame(['what' => 'says', 'negated' => true, 'claim' => "names the employer's flag", 'within_target' => ['region', 'Porter']], $steps[1]['args']);
        $this->assertSame('saved:note', $steps[2]['args']['from']);
        $this->assertFalse((new BwlAnalyzer)->check('expect says')->ok(), 'says needs what the content must convey.');
        $this->assertFalse((new BwlAnalyzer)->check('expect says "x" from somewhere')->ok(), 'from names response or a saved value.');
        $this->assertFalse((new BwlAnalyzer)->check('expect says "x" loudly')->ok(), 'an unknown word is named.');
        $after = (new BwlAnalyzer)->check('expect says "you have 3 open cases" about "how many cases do I have?" after "@porter how many cases do I have?" in region "Messages"');
        $this->assertTrue($after->ok(), json_encode($after->toArray()['problems']));
        $this->assertSame('@porter how many cases do I have?', $after->toArray()['steps'][0]['args']['after']);
    }

    public function test_every_problem_is_located_and_says_how_to_fix_it(): void
    {
        $script = (new BwlAnalyzer)->check(implode("\n", [
            'tap button "Save"',                       // 1 unknown step
            'click widget "Save"',                     // 2 unknown role
            'click button Save',                       // 3 name not quoted
            'goto client/cases',                       // 4 no leading slash
            'upload textbox "File" = C:/real.pdf',     // 5 not a test document
            'expect request POST /x -> ok',            // 6 bad status
            'expect fetch',                            // 7 no fetcher named
            'goto /client/cases/{case}',               // 8 read before saved
            'server teleport',                         // 9 unknown server op
            'server pay',                              // 10 no case
            'click button "Unclosed',                  // 11 open quote
        ]));

        $lines = array_map(fn ($p) => $p['line'], $script->toArray()['problems']);
        $this->assertSame(range(1, 11), $lines);
        $this->assertFalse($script->ok());
        $messages = array_column($script->toArray()['problems'], 'message');
        $this->assertStringContainsString('The steps are:', $messages[0]);
        $this->assertStringContainsString('Only TEST documents', $messages[4]);
        $this->assertStringContainsString('{case} is read before anything saved it', $messages[7]);
    }

    /** v0.55.3 (flows): a story does on the screen what a person does on the screen. */
    public function test_a_story_refuses_server_shortcuts_for_what_a_page_offers(): void
    {
        $script = implode("\n", [
            'save case = 42',
            'server pay case={case}',
            'scene one "One"',
            'server make file kind=passport as=pp',
            'server clock by=3d',
            'server pay case={case}',
            'server reply to={me} template=x says="Hi"',
            'server upload file={pp} on={case} slot="Passport"',
            'call POST /api/v1/cases/{case}/notes content="x"',
            'call GET /api/v1/cases/{case}',
        ]);
        $story = (new BwlAnalyzer)->check($script, ['me'], 'tab', true);
        $lines = array_column($story->toArray()['problems'], 'line');
        $this->assertSame([6, 7, 8, 9], $lines, 'setup before the first scene may pay; in a scene make, clock and a GET stay; pay, reply, upload and a POST are refused');
        $this->assertStringContainsString('"Pay now"', $story->toArray()['problems'][0]['message']);

        $this->assertTrue((new BwlAnalyzer)->check($script, ['me'])->ok(), 'the same lines are fine in a unit walk');

        // v0.55.6: nothing follows a scene's title (a scene owns its makes without being told).
        $this->assertFalse((new BwlAnalyzer)->check('scene one "One" reset')->ok());

        // v0.55.5: another party's part, done off screen in a silent part, is what a story is for.
        $silent = (new BwlAnalyzer)->check(implode("\n", [
            'save case = 42', 'save cons = c@qa.portify.test', 'scene one "One"',
            'silently as {cons}', 'call POST /api/v1/consultant/cases/{case}/notes content="x"', 'end silently',
        ]), ['me'], 'tab', true);
        $this->assertSame([], array_column($silent->toArray()['problems'], 'message'));
    }

    /** v0.55.0 (flows): scenes, hand-overs and asking Porter. */
    public function test_a_story_has_scenes_hand_overs_and_asks_porter(): void
    {
        $script = (new BwlAnalyzer)->check(implode("\n", [
            'save case = 42',
            'scene upload "Ana uploads her passport"',
            'hand over to {case}.consultant "Now you are Maya"',
            'ask porter "What happens next?"',
            'expect says "the next step"',
        ]));
        $this->assertTrue($script->ok(), json_encode($script->toArray()['problems']));
        $steps = $script->toArray()['steps'];
        $this->assertSame(['id' => 'upload', 'title' => 'Ana uploads her passport'], array_intersect_key($steps[1]['args'], ['id' => 1, 'title' => 1]));
        $this->assertSame('as', $steps[2]['verb'], 'a hand-over runs exactly as an as');
        $this->assertSame('{case}.consultant', $steps[2]['args']['person']);
        $this->assertSame('Now you are Maya', $steps[2]['args']['line']);
        $this->assertSame('What happens next?', $steps[3]['args']['question']);

        $bad = (new BwlAnalyzer)->check(implode("\n", [
            'scene upload "One"',
            'scene upload "Two"',
            'scene Upload "Three"',
            'ask porter',
            'hand to {x}',
        ]));
        $messages = array_column($bad->toArray()['problems'], 'message');
        $this->assertStringContainsString('already started on line 1', $messages[0]);
        $this->assertStringContainsString('lower-case words with dashes', $messages[1]);
        $this->assertStringContainsString('question in quotes', $messages[2]);
        $this->assertStringContainsString('hand over to', $messages[3]);
    }

    public function test_a_made_file_is_uploaded_by_its_saved_name_and_set_up_on_a_case(): void
    {
        $script = (new BwlAnalyzer)->check(implode("\n", [
            'server make case package="study permit" as=case',
            'server make file kind=passport user={case}.client variant=name_mismatch as=pp',
            'server upload file={pp} on={case} slot="Passport"',
            'upload button "Attach file" = {pp}',
        ]));
        $this->assertTrue($script->ok(), json_encode($script->toArray()['problems']));
        $steps = $script->toArray()['steps'];
        $this->assertSame('{pp}', $steps[3]['args']['document']);
        $this->assertSame('upload', $steps[2]['args']['op']);

        $bad = (new BwlAnalyzer)->check("upload button \"Attach file\" = pp\nupload button \"Attach file\" = {pp}");
        $messages = array_column($bad->toArray()['problems'], 'message');
        $this->assertStringContainsString('a file the walk made', $messages[0]);
        $this->assertStringContainsString('{pp} is read before anything saved it', $messages[1]);
    }

    public function test_a_consultants_own_subscription_is_paid_by_naming_the_consultant(): void
    {
        $script = (new BwlAnalyzer)->check('server pay what=renewal consultant={consultant}', ['consultant']);

        $this->assertTrue($script->ok(), json_encode($script->toArray()['problems']));
        $this->assertStringContainsString('consultant={consultant}', (new BwlAnalyzer)->check('server pay what=renewal')->toArray()['problems'][0]['message']);
    }

    public function test_a_guest_pays_a_link_they_were_emailed_and_the_link_key_is_saved(): void
    {
        $script = (new BwlAnalyzer)->check("server pay what=sponsor_link to=sponsor.ab12@qa.portify.test as=token
as guest
call POST /api/v1/public/tracker-sponsor/{token}/cancel", []);

        $this->assertTrue($script->ok(), json_encode($script->toArray()['problems']));
        $this->assertFalse((new BwlAnalyzer)->check('as somebody')->ok(), 'a bare word other than guest still names nobody');
    }

    public function test_on_the_server_a_step_that_needs_the_tab_is_a_note_not_an_error(): void
    {
        $script = (new BwlAnalyzer)->check("as maria.client@example.com\nclick button \"Send request\"\nexpect text \"under review\"", [], 'api');

        $this->assertTrue($script->ok());
        $this->assertSame([2, 3], array_map(fn ($p) => $p['line'], $script->toArray()['problems']));
        $this->assertSame('note', $script->toArray()['problems'][0]['severity']);
    }

    public function test_the_definition_describes_every_verb_and_expectation(): void
    {
        foreach (Bwl::verbs() as $verb => $d) {
            $this->assertNotEmpty($d['form'], $verb);
            $this->assertNotEmpty($d['says'], $verb);
        }
        foreach (Bwl::expectations() as $what => $d) {
            $this->assertStringStartsWith("expect {$what}", $d['form']);
        }
        $this->assertSame(['make', 'advance', 'setup', 'fetch', 'pay', 'upload', 'run', 'shift_dates', 'clock', 'simulate', 'phone', 'test_calendar', 'busy', 'calendar_access', 'availability', 'tab_zone', 'call_event', 'call_now', 'reply'], array_keys(Bwl::serverOps()));
        $this->assertInstanceOf(BwlParser::class, new BwlParser);
    }

    public function test_highlight_points_at_any_element_in_a_kind_and_for_a_while(): void
    {
        // v0.66.0 (owner 2026-12-18).
        $steps = (new BwlParser)->parse("highlight button \"Pay now\"\nhighlight textbox \"Amount\" kind=breathe for=2.5s\nhighlight region \"Totals\" in \"Invoice\" for=800ms kind=spotlight\nhighlight option \"Canada\" kind=flash")->steps;
        $this->assertSame(['button', 'Pay now'], $steps[0]->args['target']);
        $this->assertArrayNotHasKey('kind', $steps[0]->args);
        $this->assertSame(['kind' => 'breathe', 'ms' => 2500], array_intersect_key($steps[1]->args, ['kind' => 1, 'ms' => 1]));
        $this->assertSame('Invoice', $steps[2]->args['within']);
        $this->assertSame(['spotlight', 800], [$steps[2]->args['kind'], $steps[2]->args['ms']]);
        $this->assertSame('tab', $steps[3]->engine());

        // v0.67.0 (owner 2026-12-18): several at once, each pick in a target's full form, folded into ONE step.
        $block = "goto /x\nhighlight all kind=flash for=2s\npick button \"Remove\" in \"Documents\"\npick textbox \"Amount\"\nend highlight\nclick button \"Save\"";
        $all = (new BwlParser)->parse($block)->steps;
        $this->assertCount(3, $all, 'goto, the one highlight, click');
        $this->assertSame('highlight', $all[1]->verb);
        $this->assertSame(['kind' => 'flash', 'ms' => 2000, 'all' => true, 'targets' => [
            ['target' => ['button', 'Remove'], 'within' => 'Documents'],
            ['target' => ['textbox', 'Amount']],
        ]], $all[1]->args);
        $this->assertSame(2, $all[1]->line);
        $this->assertTrue((new BwlAnalyzer)->check($block)->ok());

        $alongside = "while highlight all kind=breathe\npick row \"Overdue\"\npick button \"Remind\"\nend highlight\nclick button \"Remind\"\nend while";
        $w = (new BwlParser)->parse($alongside)->steps;
        $this->assertSame(['while', 'click', 'end'], array_map(fn ($s) => $s->verb, $w));
        $this->assertCount(2, $w[0]->args['op']['args']['targets']);
        $this->assertTrue((new BwlAnalyzer)->check($alongside)->ok());

        $bad = fn (string $line) => (new BwlAnalyzer)->check($line)->ok();
        $this->assertFalse($bad('highlight all button "Remove"'), 'all is a block, not a one-liner');
        $this->assertFalse($bad("highlight all\nend highlight"), 'names nothing');
        $this->assertFalse($bad("highlight all\npick button \"A\""), 'never closed');
        $this->assertFalse($bad("highlight all\npick button \"A\"\nclick button \"B\"\nend highlight"), 'only picks inside');
        $this->assertFalse($bad('pick button "A"'), 'a pick on its own');
        $this->assertFalse($bad('end highlight'), 'end highlight with nothing open');
        $this->assertFalse($bad('highlight button "Pay" kind=sparkle'), 'an unknown kind');
        $this->assertFalse($bad('highlight button "Pay" for=30s'), 'longer than 10 s');
        $this->assertFalse($bad('highlight button "Pay" for=soon'), 'not a length');
    }

    public function test_an_action_rings_its_target_unless_no_highlight(): void
    {
        $steps = (new BwlParser)->parse("click button \"Save\" no-highlight\ntype textbox \"Name\" = \"Ada\" slowly no-highlight\nclick button \"Send\"")->steps;
        $this->assertTrue($steps[0]->args['no_highlight']);
        $this->assertSame(['button', 'Save'], $steps[0]->args['target']);
        $this->assertTrue($steps[1]->args['no_highlight']);
        $this->assertTrue($steps[1]->args['slowly']);
        $this->assertArrayNotHasKey('no_highlight', $steps[2]->args);
        $this->assertFalse((new BwlAnalyzer)->check('goto /x no-highlight')->ok(), 'only actions take no-highlight');

        // v0.68.0 (owner 2026-12-18): how long the ring shows first.
        $timed = (new BwlParser)->parse("click button \"Pay\" in \"Invoice\" highlight-for=1.5s\ntype textbox \"Name\" = \"Ada\" slowly highlight-for=400ms")->steps;
        $this->assertSame(1500, $timed[0]->args['highlight_ms']);
        $this->assertSame('Invoice', $timed[0]->args['within']);
        $this->assertSame(400, $timed[1]->args['highlight_ms']);
        $this->assertTrue($timed[1]->args['slowly']);
        $bad = fn (string $line) => (new BwlAnalyzer)->check($line)->ok();
        $this->assertFalse($bad('click button "Pay" highlight-for=20s'), 'over 10 s');
        $this->assertFalse($bad('click button "Pay" highlight-for=soon'), 'not a length');
        $this->assertFalse($bad('click button "Pay" highlight-for=1s no-highlight'), 'opposite things');
    }

    public function test_no_wait_lets_the_next_step_start_while_an_action_is_still_under_way(): void
    {
        $steps = (new BwlParser)->parse("upload button \"Attach file\" = test:passport no-wait\nclick button \"Send\" in \"Letter\" no-wait no-highlight\nclick button \"no-wait\"")->steps;
        $this->assertTrue($steps[0]->args['no_wait']);
        $this->assertSame(['button', 'Attach file'], $steps[0]->args['target']);
        $this->assertTrue($steps[1]->args['no_wait']);
        $this->assertTrue($steps[1]->args['no_highlight']);
        $this->assertSame('Letter', $steps[1]->args['within']);
        $this->assertArrayNotHasKey('no_wait', $steps[2]->args, 'a button of that name is a name');
        $this->assertFalse((new BwlAnalyzer)->check('goto /x no-wait')->ok(), 'only actions take no-wait');
    }

    public function test_keep_wait_marks_a_wait_a_demo_video_must_still_show(): void
    {
        $steps = (new BwlParser)->parse("click button \"Ask Porter\" keep-wait\ngoto /dashboard keep-wait\nwait_for text \"Here is what I found\" within=60s keep-wait\nclick button \"keep-wait\"")->steps;
        $this->assertTrue($steps[0]->args['keep_wait']);
        $this->assertSame('/dashboard', $steps[1]->args['path']);
        $this->assertTrue($steps[1]->args['keep_wait']);
        $this->assertTrue($steps[2]->args['keep_wait']);
        $this->assertArrayNotHasKey('keep_wait', $steps[3]->args, 'a button of that name is a name');
        $this->assertFalse((new BwlAnalyzer)->check('expect page_healthy keep-wait')->ok(), 'only steps that wait for the page take keep-wait');
    }

    public function test_while_runs_say_or_highlight_alongside_the_steps_up_to_end_while(): void
    {
        $walk = "goto /cases\nwhile say \"The consultant opens the case\" detail \"Watch the tabs.\"\nclick link \"Case 1\"\nclick tab \"Documents\"\nend while\nwhile highlight region \"Totals\" kind=breathe\nexpect text \"Total\"\nend while";
        $steps = (new BwlParser)->parse($walk)->steps;
        $this->assertSame('while', $steps[1]->verb);
        $this->assertSame('say', $steps[1]->args['op']['verb']);
        $this->assertSame('The consultant opens the case', $steps[1]->args['op']['args']['caption']);
        $this->assertSame('tab', $steps[4]->engine(), 'end while waits in the tab');
        $this->assertSame(['verb' => 'highlight', 'args' => ['target' => ['region', 'Totals'], 'kind' => 'breathe']], $steps[5]->args['op']);
        $this->assertTrue((new BwlAnalyzer)->check($walk)->ok());

        $bad = fn (string $script) => (new BwlAnalyzer)->check($script)->ok();
        $this->assertFalse($bad("while click button \"Pay\"\nend while"), 'a page action cannot run alongside');
        $this->assertFalse($bad("while say \"A\"\nclick button \"B\""), 'never closed');
        $this->assertFalse($bad("click button \"B\"\nend while"), 'end while with no while');
        $this->assertFalse($bad("while say \"A\"\nwhile say \"B\"\nend while\nend while"), 'no while inside a while');
        $this->assertFalse($bad("if visible button \"X\"\nwhile say \"A\"\nend if\nend while"), 'blocks never cross');
        $this->assertTrue($bad("while say \"A\"\nif visible button \"X\"\nclick button \"X\"\nend if\nend while"), 'an if inside a while is fine');
        $this->assertFalse($bad('while say ""'.PHP_EOL.'end while'), 'the caption rules hold');
    }

    public function test_test_calendars_and_test_calls_say_what_they_need(): void
    {
        $analyzer = new BwlAnalyzer;
        $ok = fn (string $line) => $analyzer->check($line, ['consultant', 'meeting', 'client', 'cal'], 'api')->ok();
        $this->assertTrue($ok("server test_calendar person={consultant} provider=google zone=Europe/London as=cal\nserver busy calendar={cal} blocks=\"Mon 09:00-11:00 | 2026-12-09 23:00-01:00 America/Vancouver\""));
        $this->assertTrue($ok('server busy calendar={cal} blocks=""'), 'an empty list clears them');
        $this->assertTrue($ok('server calendar_access calendar={cal} lost=true'));
        $this->assertTrue($ok('server call_event meeting={meeting} type=joined person={client}'));
        $this->assertTrue($ok('server call_event meeting={meeting} type=transcript lines="Host: Hello | Guest: Hi"'));
        $this->assertTrue($ok('server call_event meeting={meeting} type=ended'));

        $this->assertFalse($ok('server test_calendar person={consultant} provider=yahoo as=cal'));
        $this->assertFalse($ok('server busy calendar={cal} blocks="Someday 09:00-11:00"'));
        $this->assertFalse($ok('server calendar_access calendar={cal}'));
        $this->assertFalse($ok('server call_event meeting={meeting} type=joined'), 'who joined');
        $this->assertFalse($ok('server call_event meeting={meeting} type=transcript'), 'what was said');
        $this->assertFalse($ok('server call_event meeting={meeting} type=waved'));
        // Inside the call (multi-party test calls, owner 2026-12-17).
        $this->assertTrue($ok('server call_event meeting={meeting} type=chat person={client} text="Is my passport enough?"'));
        $this->assertTrue($ok('server call_event meeting={meeting} type=hand'));
        $this->assertTrue($ok('server call_event meeting={meeting} type=react emoji=👍'));
        $this->assertTrue($ok('server call_event meeting={meeting} type=ask slot="Passport"'));
        $this->assertTrue($ok('server call_event meeting={meeting} type=upload slot="Passport"'));
        $this->assertFalse($ok('server call_event meeting={meeting} type=chat'), 'what they write');
        $this->assertFalse($ok('server call_event meeting={meeting} type=ask'), 'which document');

        $this->assertTrue($ok('server call_now meeting={meeting}'));
        $this->assertTrue($ok('server call_now meeting={meeting} in=5'));
        $this->assertTrue($analyzer->check("server call_now case={case} as=call\ngoto /consultant/calendar/{call}/room", ['case'], 'api')->ok(), 'the case\'s call, booked if it is not yet, saved as {call}');
        $this->assertFalse($ok('server call_now'), 'which call');
        $this->assertFalse($ok('server call_now meeting={meeting} in=90'), 'too far ahead');

        $this->assertTrue($ok('server tab_zone zone=Asia/Tokyo'));
        $this->assertTrue($ok('server tab_zone zone=""'), 'the device\'s own back');
        $this->assertFalse($ok('server tab_zone zone=Mars/Olympus'));
        $this->assertFalse($ok('server tab_zone'));

        $this->assertTrue($ok('server availability person={consultant} hours="Mon-Fri 09:00-17:00 | Sat 10:00-12:00" zone=America/Toronto'));
        $this->assertTrue($ok('server availability person={consultant} hours="Tue,Thu 18:00-20:00"'));
        $this->assertTrue($ok('server availability person={consultant} hours=""'), 'closes every day');
        $this->assertFalse($ok('server availability person={consultant}'), 'what the hours are');
        $this->assertFalse($ok('server availability hours="Mon 09:00-17:00"'), 'whose hours');
        $this->assertFalse($ok('server availability person={consultant} hours="weekdays 9 to 5"'));
        $this->assertFalse($ok('server availability person={consultant} hours="Mon 09:00-17:00" zone=Mars/Olympus'));
    }

    public function test_a_reply_names_the_email_it_answers_and_says_or_attaches_something(): void
    {
        $analyzer = new BwlAnalyzer;
        $this->assertTrue($analyzer->check('server reply to={client.email} template=case-document-request-sent attach="test:Bank statement"', ['client'], 'api')->ok());
        $this->assertTrue($analyzer->check('server reply to=maria@qa.portify.test template=new-message says="Yes" as=someone.else@qa.portify.test', [], 'api')->ok());
        $this->assertFalse($analyzer->check('server reply to=maria@qa.portify.test says="Yes"', [], 'api')->ok());
        $this->assertFalse($analyzer->check('server reply to=client template=new-message says="Yes"', [], 'api')->ok());
        $this->assertFalse($analyzer->check('server reply to=maria@qa.portify.test template=new-message', [], 'api')->ok());
    }

    public function test_an_email_simulation_names_its_address_and_every_other_simulation_its_case(): void
    {
        $this->assertTrue((new BwlAnalyzer)->check('server simulate event=email_rejected to={client} reason="No such mailbox"', ['client'], 'api')->ok());
        $this->assertFalse((new BwlAnalyzer)->check('server simulate event=email_rejected', [], 'api')->ok(), 'an email event needs to=');
        $this->assertFalse((new BwlAnalyzer)->check('server simulate event=card_declined to={client}', ['client'], 'api')->ok(), 'any other event still needs case=');
        $this->assertTrue((new BwlAnalyzer)->check('server simulate case={case} event=card_declined', ['case'], 'api')->ok());
    }

    /** v0.54.3: the mail service failing for one test address is about that address, like an email event. */
    public function test_a_mail_outage_names_its_address_not_a_case(): void
    {
        $this->assertTrue((new BwlAnalyzer)->check('server simulate event=mail_down to={client} minutes=10', ['client'], 'api')->ok());
        $this->assertTrue((new BwlAnalyzer)->check('server simulate event=mail_restored to={client}', ['client'], 'api')->ok());
        $this->assertFalse((new BwlAnalyzer)->check('server simulate event=mail_down', [], 'api')->ok(), 'an outage needs to=');
        // v0.54.4: a test applicant's account setup failing is about that address too.
        $this->assertTrue((new BwlAnalyzer)->check('server simulate event=setup_fails to={applicant}', ['applicant'], 'api')->ok());
        $this->assertFalse((new BwlAnalyzer)->check('server simulate event=setup_fails', [], 'api')->ok(), 'a setup failure needs to=');
        // v0.77.0: the AI service not answering one test admin.
        $this->assertTrue((new BwlAnalyzer)->check('server simulate event=ai_down to={admin} minutes=5', ['admin'], 'api')->ok());
        $this->assertTrue((new BwlAnalyzer)->check('server simulate event=ai_restored to={admin}', ['admin'], 'api')->ok());
        $this->assertFalse((new BwlAnalyzer)->check('server simulate event=ai_down', [], 'api')->ok(), 'an AI outage needs to=');
    }

    public function test_the_spec_taught_to_the_model_names_every_verb_op_and_expectation(): void
    {
        $spec = BwlSpec::text();
        foreach (Bwl::verbs() as $verb => $v) {
            $this->assertStringContainsString($v['form'], $spec, $verb);
        }
        foreach (array_keys(Bwl::serverOps()) as $op) {
            $this->assertStringContainsString('server '.$op, $spec);
        }
        foreach (Bwl::expectations() as $e) {
            $this->assertStringContainsString($e['form'], $spec);
        }
        $this->assertStringContainsString('never type card numbers', $spec);
        // v0.75.0 (owner 2026-12-21): advancing past a payment step pays it; server pay is for HOW it is paid.
        $this->assertStringContainsString('never advance to the payment, server pay, then advance again', $spec);
        $this->assertStringContainsString('wait_for ... within=', $spec);
    }

    public function test_a_server_walk_calls_routes_as_the_person(): void
    {
        $script = (new BwlAnalyzer)->check("as maria@example.com
call POST /api/v1/client/cases/{case}/journey/instalment-unlock-request reason=\"Two payments help\"", ['case'], 'api');

        $this->assertTrue($script->ok(), json_encode($script->toArray()['problems']));
        $this->assertSame([], $script->problems);
        $step = $script->toArray()['steps'][1];
        $this->assertSame('server', $step['engine']);
        $this->assertSame(['method' => 'POST', 'path' => '/api/v1/client/cases/{case}/journey/instalment-unlock-request', 'body' => ['reason' => 'Two payments help']], $step['args']);
    }
    /** v0.41.0: a record the product made is saved by the walk's own named fetch; save keeps path, response and words. */
    public function test_a_walk_saves_an_id_the_product_made_by_its_named_fetch_or_the_last_answer(): void
    {
        $script = (new BwlAnalyzer)->check(implode("\n", [
            'server make create_test_case client=maria@example.com package="study permit" as=case',
            'server fetch pending_request case={case} as=request',
            'save payment = "response:data.id"',
            'call POST /api/v1/admin/finance/instalment-unlock-requests/{request.id}/approve',
        ]), [], 'api');

        $this->assertTrue($script->ok(), implode(' ', array_map(fn ($p) => $p->message, $script->problems)));
        $this->assertSame('response:data.id', $script->toArray()['steps'][2]['args']['value']);

        // The {case} the fetch reads is a read like any other: it must be saved first.
        $early = (new BwlAnalyzer)->check('server fetch pending_request case={case} as=request', [], 'api');
        $this->assertFalse($early->ok());
        $this->assertStringContainsString('{case} is read before anything saved it', $early->problems[0]->message);
    }
    public function test_who_must_be_an_email_a_saved_name_or_every_admin(): void
    {
        $script = (new BwlAnalyzer)->check(implode("\n", [
            'as client',
            'expect notification to=consultant event="request"',
            'expect email to=admins template=x',
            'as maria@example.com',
            'expect email to={me} template=x',
        ]), ['me'], 'api');

        $errors = array_values(array_filter($script->problems, fn ($p) => $p->severity === 'error'));
        $this->assertSame([1, 2], array_map(fn ($p) => $p->line, $errors));
        $this->assertStringContainsString('"client" is nobody', $errors[0]->message);
    }
}
