<?php

namespace Shirahcan\QaKit\Tests;

use PHPUnit\Framework\TestCase;
use Shirahcan\QaKit\Bwl\BwlParser;
use Shirahcan\QaKit\Bwl\GuidedChecklist;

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

    public function test_file_label_reads_as_words(): void
    {
        $this->assertSame('test bank statement', GuidedChecklist::fileLabel('test:bank-statement'));
    }
}
