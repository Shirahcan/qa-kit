<?php

namespace Shirahcan\QaKit\Tests;

use PHPUnit\Framework\TestCase;
use Shirahcan\QaKit\Bwl\BwlParser;
use Shirahcan\QaKit\Generate\AuditGate;
use Shirahcan\QaKit\Generate\DumpReader;

/** The code-level audit of a generated walk (v0.17.0): each fault named with its line; a clean walk passes. */
class AuditGateTest extends TestCase
{
    private function reader(): DumpReader
    {
        return new class implements DumpReader
        {
            private function same(string $pattern, string $path): bool
            {
                $a = explode('/', trim($pattern, '/'));
                $b = explode('/', trim($path, '/'));
                if (count($a) !== count($b)) {
                    return false;
                }
                foreach ($a as $i => $seg) {
                    if ($seg !== $b[$i] && ! str_starts_with($seg, '{') && ! str_starts_with($b[$i], '{')) {
                        return false;
                    }
                }

                return true;
            }

            public function route(string $method, string $uri): ?array
            {
                return $method === 'POST' && $this->same('api/v1/client/consultations/book', $uri)
                    ? ['roles' => ['client'], 'fields' => ['case_id', 'slot_id']] : null;
            }

            public function page(string $path): bool
            {
                return $this->same('/client/cases/{id}', $path);
            }

            public function pageWords(string $path): ?array
            {
                return $this->page($path) ? ['Your case', 'Book the first call', 'Your call is booked'] : null;
            }

            public function wordsAnywhere(string $words): bool
            {
                return false;
            }

            public function template(string $slug): ?array
            {
                return $slug === 'consultation-booked' ? ['subject' => 'Your call is booked'] : null;
            }

            public function model(string $name): ?array
            {
                return $name === 'Consultation' ? ['fields' => ['case_id', 'status']] : null;
            }

            public function operation(string $key): bool
            {
                return $key === 'create_test_case';
            }

            public function audienceOf(string $person): ?string
            {
                return str_contains($person, 'consultant') ? 'consultant' : 'client';
            }
        };
    }

    private function audit(string $walk): array
    {
        return (new AuditGate)->check((new BwlParser)->parse($walk), $this->reader());
    }

    public function test_a_demo_highlights_only_what_the_page_shows(): void
    {
        $walk = "server make create_test_case as=case
as maria.client@example.com
goto /client/cases/{case}
";
        $this->assertSame([], $this->audit($walk.'say "Book the first call" detail "Free and 15 minutes." on button "Book the first call"'));
        $this->assertSame([], $this->audit($walk.'say "Here is the case"'), 'a caption with nothing to highlight is never checked');
        $bad = $this->audit($walk.'say "Pay now" on button "Pay now"');
        $this->assertSame(4, $bad[0]['line']);
        $this->assertStringContainsString('"Pay now" is not on /client/cases/{case}', $bad[0]['problem']);

        // v0.67.1: a highlight, every pick of a highlight all, and the op of a while are held to the same check.
        $this->assertSame([], $this->audit($walk.'highlight button "Book the first call" kind=breathe'));
        $this->assertNotSame([], $this->audit($walk.'highlight button "Pay now"'));
        $this->assertNotSame([], $this->audit($walk."highlight all\npick button \"Book the first call\"\npick button \"Pay now\"\nend highlight"), 'one missing pick is named');
        $this->assertNotSame([], $this->audit($walk."while say \"Pay\" on button \"Pay now\"\nend while"));
        $this->assertSame([], $this->audit($walk."while highlight button \"Book the first call\"\nend while"));
    }

    public function test_negated_words_need_not_be_in_the_code_and_a_negated_control_still_must(): void
    {
        $walk = "server make create_test_case as=case\nas maria.client@example.com\ngoto /client/cases/{case}\n";
        $this->assertSame([], $this->audit($walk.'expect not text "Pay now"'), 'words that must be absent are absent from the code too');
        $this->assertNotSame([], $this->audit($walk.'expect not disabled button "Pay now"'), 'not disabled names a control that must be there');
    }

    public function test_words_on_a_dynamic_text_line_are_left_to_the_auditor_and_nothing_else_is(): void
    {
        // Portify 2026-12-05: `toast.success(n === 0 ? 'Nothing was unread.' : ...)` is in no extracted page text.
        $walk = <<<'BWL'
server make create_test_case as=case
as maria.client@example.com
goto /client/cases/{case}
click button "Book the first call"
# dynamic text: "Nothing was unread." source #338
expect toast "Nothing was unread."
expect text "Not dynamic and not here"
BWL;
        $problems = (new AuditGate)->check((new BwlParser)->parse($walk), $this->reader(), [], 'tab', $walk);

        $this->assertCount(1, $problems);
        $this->assertStringContainsString('Not dynamic and not here', $problems[0]['problem']);
        $this->assertSame(['Nothing was unread.'], AuditGate::dynamicText($walk));
        // Without the script the gate checks every word, as before.
        $this->assertCount(2, $this->audit($walk));
    }

    public function test_a_clean_walk_passes(): void
    {
        $this->assertSame([], $this->audit(<<<'BWL'
server make create_test_case as=case
as maria.client@example.com
goto /client/cases/{case}
click button "Book the first call"
call POST /api/v1/client/consultations/book case_id={case} slot_id=1
expect text "Your call is booked"
expect email to=maria.client@example.com template=consultation-booked
expect not email to=maria.client@example.com template=consultation-booked
BWL));
    }

    public function test_each_fault_is_named_with_its_line(): void
    {
        $problems = $this->audit(<<<'BWL'
server make create_imaginary_case as=case
as maria.client@example.com
goto /client/nowhere
call POST /api/v1/client/consultations/cancel case_id={case}
call POST /api/v1/client/consultations/book case_id={case} colour=blue
expect text "Hooray, all done"
expect email to=maria.client@example.com template=made-up-template
expect fetch imaginary_booking case={case}
expect not email to=maria.client@example.com template=also-made-up
BWL);
        $lines = array_column($problems, 'problem', 'line');

        $this->assertStringContainsString('no test-data operation "create_imaginary_case"', $lines[1]);
        $this->assertStringContainsString('no page at /client/nowhere', $lines[3]);
        $this->assertStringContainsString('no route POST', $lines[4]);
        $this->assertStringContainsString('takes no field colour', $lines[5]);
        $this->assertStringContainsString('"Hooray, all done" is not on', $lines[6]);
        $this->assertStringContainsString('no email template "made-up-template"', $lines[7]);
        $this->assertStringContainsString('no fetcher named "imaginary_booking"', $lines[8]);
        $this->assertStringContainsString('no email template "also-made-up"', $lines[9], 'a negated check is audited like its positive');
    }

    public function test_a_route_for_another_audience_is_refused(): void
    {
        $problems = $this->audit("server make create_test_case as=case\nas pat.consultant@example.com\ncall POST /api/v1/client/consultations/book case_id={case}");

        $this->assertStringContainsString('A consultant cannot call', $problems[0]['problem']);
    }
}
