<?php

namespace Shirahcan\QaKit\Tests;

use PHPUnit\Framework\TestCase;
use Shirahcan\QaKit\Bwl\BwlParser;
use Shirahcan\QaKit\Bwl\GuidedChecklist;

/** @param  list<array<string, mixed>>  $items  @return array<string, mixed> the first server item */
function collect_server(array $items): array
{
    foreach ($items as $it) {
        if (($it['kind'] ?? null) === 'server') {
            return $it;
        }
    }

    return [];
}

/** The tester's checklist for a walk they run themselves, built from the walk's own parsed steps (owner 2026-12-07). */
class GuidedChecklistTest extends TestCase
{
    private const WALK = <<<'BWL'
save case = 42
as {case}.client
goto /client/cases/{case}
type textbox "Comments" = "Two payments, please."
upload button "Attach file" = test:bank-statement
click button "Send request"
expect text "under review"
as {me}
goto /admin/finance
save total = 3
expect visible button "Approve"
BWL;

    /** @return array{items: list<array<string, mixed>>, people: list<string>} */
    private function build(int $setup): array
    {
        $script = (new BwlParser)->parse(self::WALK);
        $this->assertTrue($script->ok(), json_encode($script->toArray()['problems']));

        return GuidedChecklist::build($script->toArray()['steps'], $setup);
    }

    public function test_items_split_by_person_and_page_and_start_where_the_setup_left_off(): void
    {
        $out = $this->build(3);

        $this->assertSame(['{case}.client', '{me}'], $out['people']);
        $this->assertCount(2, $out['items']);
        $this->assertSame('{case}.client', $out['items'][0]['person']);
        $this->assertSame('/client/cases/{case}', $out['items'][0]['path']);
        $this->assertSame('{me}', $out['items'][1]['person']);
        $this->assertSame('/admin/finance', $out['items'][1]['path']);
    }

    public function test_lines_carry_plain_words_and_what_copy_and_use_need(): void
    {
        $lines = $this->build(3)['items'][0]['lines'];

        $this->assertSame('do', $lines[0]['kind']);
        $this->assertSame('Two payments, please.', $lines[0]['value']);
        $this->assertSame(['textbox', 'Comments'], $lines[0]['target']);
        $this->assertSame('test:bank-statement', $lines[1]['document']);
        $this->assertStringContainsString('test bank statement', $lines[1]['text']);
        $this->assertSame("Press \u{201C}Send request\u{201D}", $lines[2]['text']);
        $this->assertSame('see', $lines[3]['kind']);
        $this->assertStringContainsString('under review', $lines[3]['text']);
    }

    public function test_quiet_steps_give_nothing_to_the_tester(): void
    {
        $lines = $this->build(3)['items'][1]['lines'];

        $this->assertCount(1, $lines);
        $this->assertSame(['button', 'Approve'], $lines[0]['target']);
    }

    public function test_the_walks_own_evidence_and_data_reads_stay_off_the_checklist(): void
    {
        $script = (new BwlParser)->parse(<<<'BWL'
as {me}
goto /admin/finance
click button "Approve"
expect request POST /approve -> 200
server fetch plan case={case} as=plan
expect text "Approved"
BWL);
        $this->assertTrue($script->ok(), json_encode($script->toArray()['problems']));
        $items = GuidedChecklist::build($script->toArray()['steps'], 2)['items'];

        // The page's own request stays off the card; the data read is the server's, in an item of its own.
        $this->assertSame(['do'], array_column($items[0]['lines'], 'kind'));
        $this->assertSame('server', $items[1]['kind']);
        $this->assertSame(['server fetch plan case={case} as=plan'], $items[1]['raws']);
        $this->assertSame(['see'], array_column($items[2]['lines'], 'kind'));
    }

    /** Owner 2026-12-10: a clock move and "the client was notified" are done by the server, in order, for the tester. */
    public function test_what_no_tester_can_do_is_a_server_item_with_its_lines_and_saves(): void
    {
        $script = (new BwlParser)->parse(<<<'BWL'
server make user first_name="Alma" last_name="Alerts" as=client
as {me}
goto /consultant/messages
click button "Send message"
save note = "x"
server clock case={case} by=3d
server fetch msg conv={conv} as=msg
expect fetch message_notification msg={msg} client_id={client} count=1
expect not console_errors
BWL);
        $this->assertTrue($script->ok(), json_encode($script->toArray()['problems']));
        $out = GuidedChecklist::build($script->toArray()['steps'], 3);

        $this->assertSame(['{client}', '{me}'], $out['people'], 'A person the walk makes can be switched to.');
        $this->assertCount(3, $out['items']);
        $server = $out['items'][1];
        $this->assertSame('server', $server['kind']);
        $this->assertSame(['save note = "x"', 'server clock case={case} by=3d', 'server fetch msg conv={conv} as=msg',
            'expect fetch message_notification msg={msg} client_id={client} count=1'], $server['raws']);
        $this->assertSame(["Move the test\u{2019}s clock forward 3d", 'Look up the msg', 'Check there is a message notification (exactly 1)'],
            array_column($server['lines'], 'text'));
        $this->assertSame('see', $out['items'][2]['lines'][0]['kind']);
    }

    public function test_a_call_is_sent_by_the_server_as_the_person_the_walk_is_acting_as(): void
    {
        // Owner 2026-12-17: "Server steps are supposed to auto-run on manual walks". A `call` has no page behind it.
        $script = (new BwlParser)->parse(<<<'BWL'
as {me}
goto /admin/finance
call POST /api/v1/messaging/attachments/{att}/add-to-checklist checklist_item_id={item}
server make create_test_person first_name="Gail" last_name="Guided" as=other
BWL);
        $this->assertTrue($script->ok(), json_encode($script->toArray()['problems']));
        $items = GuidedChecklist::build($script->toArray()['steps'], 2)['items'];

        $this->assertCount(1, $items);
        $this->assertSame('server', $items[0]['kind']);
        $this->assertSame(['Send the request POST /api/v1/messaging/attachments/{att}/add-to-checklist (what the page would send)', 'Make test data: create test person'],
            array_column($items[0]['lines'], 'text'));
        $this->assertSame('as {me}', $items[0]['raws'][0], 'sent as the person the tester is at that point');
    }

    public function test_a_guest_call_and_the_checks_of_it_run_on_the_server_and_the_page_part_goes_on(): void
    {
        // Lanre 2026-12-17: step 3 "Do 'accept' on this page" as a guest, nothing to press; step 4 then found no request.
        $script = (new BwlParser)->parse(<<<'BWL'
as {partner}
goto /partner/team
click button "Send invitation"
as guest
call POST /api/v1/public/partner-team-invitation/{token}/accept password="x"
expect request POST /public/partner-team-invitation/{token}/accept -> 201
expect response data.ok = "1"
as mira@qa.portify.test
goto /partner/onboarding
expect request POST /partner/team/invitations -> 201
BWL);
        $this->assertTrue($script->ok(), json_encode($script->toArray()['problems']));
        $items = GuidedChecklist::build($script->toArray()['steps'], 0)['items'];

        $server = collect_server($items);
        $this->assertSame(['as guest', 'call POST /api/v1/public/partner-team-invitation/{token}/accept password="x"',
            'expect request POST /public/partner-team-invitation/{token}/accept -> 201', 'expect response data.ok = "1"'], $server['raws']);
        $this->assertSame(['Send the request POST /api/v1/public/partner-team-invitation/{token}/accept (what the page would send)',
            'Check that request answered 201', 'Check what it answered: data.ok'], array_column($server['lines'], 'text'));
    }

    public function test_a_code_the_tester_types_next_is_read_in_place_not_after_the_page_steps(): void
    {
        // Lanre 2026-12-17 (byo-consultant-signs-up): the code rode along with the LAST server item.
        $script = (new BwlParser)->parse(<<<'BWL'
as guest
goto /start-practice
click button "Create my account"
save code = "code: sol@qa.portify.test"
type textbox "Verification code" = "{code}"
click button "Verify and continue"
server fetch cuser run={run} as=cuser
BWL);
        $this->assertTrue($script->ok(), json_encode($script->toArray()['problems']));
        $items = GuidedChecklist::build($script->toArray()['steps'], 0)['items'];

        $this->assertSame('server', $items[1]['kind']);
        $this->assertSame(['save code = "code: sol@qa.portify.test"'], $items[1]['raws']);
        $this->assertSame('Read the code sent to sol@qa.portify.test (you type it next)', $items[1]['lines'][0]['text']);
        $this->assertNotSame('server', $items[2]['kind'] ?? null, 'the tester types it after the read');
        $this->assertNotContains('save code = "code: sol@qa.portify.test"', $items[3]['raws'] ?? []);
    }

    public function test_a_notification_is_an_item_for_the_person_told_and_the_walk_goes_back_after(): void
    {
        $script = (new BwlParser)->parse(<<<'BWL'
server make user role=admin first_name="Test" last_name="Admin" as=admin
as {client}
goto /client/messages
click button "Send message"
expect notification to={admin} event="message flagged"
expect text "Sent"
expect notification to=admins event="paid twice"
BWL);
        $this->assertTrue($script->ok(), json_encode($script->toArray()['problems']));
        $out = GuidedChecklist::build($script->toArray()['steps'], 3);

        $this->assertContains('{admin}', $out['people'], 'the person told can be jumped to');
        $this->assertSame(['{client}', '{admin}', '{client}', '{client}'], array_column($out['items'], 'person'));
        $this->assertNull($out['items'][1]['path'], 'the admin starts on their own home page');
        $this->assertStringContainsString("a notification about \u{201C}message flagged\u{201D} is there", $out['items'][1]['lines'][0]['text']);
        $this->assertSame('/client/messages', $out['items'][2]['path'], 'back to where the walk was');
        // "Every admin" is nobody a tester can be: the server checks it for them (2026-12-10).
        $this->assertSame('server', $out['items'][3]['kind']);
        $this->assertStringContainsString('Check every admin was notified', $out['items'][3]['lines'][0]['text']);
    }

    /** v0.55.0 (flows): items carry their scene; a hand-over carries its line; asking Porter is an item line. */
    public function test_a_flow_story_is_told_in_scenes_with_hand_overs(): void
    {
        $script = (new BwlParser)->parse(implode("\n", [
            'save case = 42',
            'as {case}.client',
            'scene upload "Ana uploads her passport"',
            'goto /client/cases/{case}',
            'click button "Upload"',
            'scene review "Her consultant looks at it"',
            'hand over to {case}.consultant "Now you are Maya, her consultant"',
            'goto /consultant/cases/{case}',
            'ask porter "Is this passport readable?"',
        ]));
        $out = GuidedChecklist::build($script->toArray()['steps'], 2);

        $this->assertSame(['upload', 'review'], array_column(array_column($out['items'], 'scene'), 'id'));
        $this->assertSame('Now you are Maya, her consultant', $out['items'][1]['handover']);
        $this->assertSame('{case}.consultant', $out['items'][1]['person']);
        $this->assertStringContainsString('Is this passport readable?', $out['items'][1]['lines'][0]['text']);
    }

    public function test_end_if_is_never_a_server_item(): void
    {
        $script = (new BwlParser)->parse(<<<'BWL'
as {owner}
goto /consultant/settings/profile
if visible button "more settings sections"
  click button "more settings sections"
  click menuitem "Team"
else
  click link "Team"
end if
wait_for text "Members"
server fetch firm owner_uid={owner_uid} as=firm
click button "Invite member"
BWL);
        $this->assertTrue($script->ok(), json_encode($script->toArray()['problems']));
        $items = GuidedChecklist::build($script->toArray()['steps'], 1)['items'];

        foreach ($items as $item) {
            foreach ($item['raws'] ?? [] as $raw) {
                $this->assertStringNotContainsString('end if', $raw, 'the close of a block is not sent to the server');
            }
        }
        $servers = array_values(array_filter($items, fn ($i) => ($i['kind'] ?? null) === 'server'));
        $this->assertCount(1, $servers, 'only the fetch is the server\'s');
        $this->assertSame(['server fetch firm owner_uid={owner_uid} as=firm'], array_values(array_filter($servers[0]['raws'], fn ($r) => ! str_starts_with($r, 'as '))));
    }

    public function test_file_label_reads_as_words(): void
    {
        $this->assertSame('test bank statement', GuidedChecklist::fileLabel('test:bank-statement'));
        $this->assertSame('test file made as pp', GuidedChecklist::fileLabel('{pp}'));
    }
}
