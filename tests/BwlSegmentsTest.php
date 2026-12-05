<?php

namespace Shirahcan\QaKit\Tests;

use PHPUnit\Framework\TestCase;
use Shirahcan\QaKit\Bwl\BwlParser;
use Shirahcan\QaKit\Bwl\BwlSegments;

/** A walk cut at each goto, pinned to the page record it was written from (owner 2026-12-04, page by page). */
final class BwlSegmentsTest extends TestCase
{
    private const WALK = <<<'BWL'
# read: page #12, page #20
server make create_test_person as=client
server make create_test_case client={client} as=case
as {client}
# page #12
goto /client/cases/{case}/journey
say "The client says who it is for"
click button "No, it is for me"
click button "Continue"
expect request POST /api/proxy/v1/client/cases/{case}/who-for -> 200

goto /client/cases/{case}/journey/declaration-and-signature
type textbox "Type your full legal name" = "Priya Nair"
expect text "Declaration & Signature"
expect record CaseAgreement where case_id={case} status=signed
expect email to={client} template=agreement-signed-notification
BWL;

    public function test_a_walk_is_cut_at_each_goto_with_its_pin_and_person(): void
    {
        $s = BwlSegments::of(self::WALK);

        $this->assertCount(3, $s);
        [$journey, $declaration, $off] = $s;
        $this->assertTrue($journey['page']);
        $this->assertSame('/client/cases/{case}/journey', $journey['path']);
        $this->assertSame(12, $journey['pin']);
        $this->assertSame('{client}', $journey['as']);
        $this->assertSame([6, 7, 8, 9, 10], $journey['lines'], 'the caption and the request it sends belong to the page');
        $this->assertNull($declaration['pin'], 'a blank line is skipped, and no pin is no pin');
        $this->assertSame([12, 13, 14], $declaration['lines']);
        $this->assertFalse($off['page']);
        $this->assertSame([2, 3, 4, 15, 16], $off['lines'], 'server, as, records and emails keep their line numbers off the page');
    }

    public function test_a_screen_change_on_one_page_is_re_pinned(): void
    {
        $s = BwlSegments::of("# page #12\ngoto /client/cases/{case}/journey\nclick button \"Continue\"\n# page #15\nclick button \"I've Read the Agreement\"\n\n# page #20\n\ngoto /client/cases/{case}/journey/declaration-and-signature\nexpect text \"Declaration\"");

        $this->assertSame([12, 15], $s[0]['pins'], 'the journey changed screen: two records');
        $this->assertSame([20], $s[1]['pins'], 'a pin before the next goto is that goto\'s, even across blank lines');
        $this->assertSame(20, $s[1]['pin']);
    }

    public function test_a_page_step_names_its_label(): void
    {
        $steps = (new BwlParser)->parse("click button \"No, it is for me\"\nexpect text \"Shirah\"\nexpect visible button \"Continue\"\nlook")->steps;

        $this->assertSame(['No, it is for me', 'Shirah', 'Continue', null], array_map([BwlSegments::class, 'label'], $steps));
    }

    public function test_a_walk_with_no_goto_is_one_off_page_segment(): void
    {
        $s = BwlSegments::of("server make create_test_case as=case\nexpect record CaseModel where id={case}");

        $this->assertCount(1, $s);
        $this->assertFalse($s[0]['page']);
    }

    public function test_an_opening_caption_before_the_first_goto_is_judged_with_that_page(): void
    {
        $s = BwlSegments::of("as guest
say \"A signed-out visitor opens the employer page\"
# page #405
goto /for-employers
expect text \"For employers\"
# page #262
goto /for-employers/get-started
say \"The form\"");

        $this->assertSame([2, 4, 5], $s[0]['lines'], 'the caption joins the page it introduces (Portify 2026-12-05)');
        $this->assertSame(4, $s[0]['at']);
        $this->assertSame(405, $s[0]['pin']);
        $this->assertSame([405], $s[0]['pins']);
        $this->assertSame([7, 8], $s[1]['lines']);
        $this->assertSame([1], $s[2]['lines'], 'as stays off the page');
        $this->assertSame([1, 2], BwlSegments::of("as guest
say \"No page here\"")[0]['lines'], 'no goto: the caption stays off the page');
    }
}
