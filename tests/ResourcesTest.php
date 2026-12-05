<?php

namespace Shirahcan\QaKit\Tests;

use Shirahcan\QaKit\Resources\Chunker;
use Shirahcan\QaKit\Resources\QaResource;
use Shirahcan\QaKit\Resources\ResourceReads;
use Shirahcan\QaKit\Resources\ResourceSearch;
use Shirahcan\QaKit\Resources\ResourceStore;

/** Resources, chunks, search and reads (v0.29.0, owner 2026-12-05, plan porter-resource-memory 1-3). */
class ResourcesTest extends RegisterTestCase
{
    private function code(int $lines): string
    {
        return implode("\n", array_map(fn ($n) => "const line{$n} = 'value number {$n} of the component';", range(1, $lines)));
    }

    public function test_the_same_content_keeps_its_number_and_a_change_gets_a_new_one(): void
    {
        $store = new ResourceStore;
        $a = $store->put('source', 'frontend/src/a.tsx', 'one');
        $b = $store->put('source', 'frontend/src/a.tsx', 'one');
        $c = $store->put('source', 'frontend/src/a.tsx', 'two');

        $this->assertSame($a->id, $b->id);
        $this->assertNotSame($a->id, $c->id);
        $this->assertSame("source #{$a->id}", $a->handle());
        $this->assertSame(12, ResourceStore::numberOf('page #12'));
        $this->assertNull(ResourceStore::numberOf('/client/cases/12'));
    }

    public function test_a_page_is_found_by_its_url_pattern_and_its_audience(): void
    {
        $store = new ResourceStore;
        $url = '/client/cases/01a243aa-ec9a-7391-861c-983980c6a2bf/journey';
        $p = $store->put('page', $url, json_encode(['look' => ['buttons' => ['Book the first call']]]), 'client', 'maria@example.com');
        $store->put('page', $url, json_encode(['look' => ['buttons' => ['Other']]]), 'consultant');

        $this->assertSame($url, $p->locator, 'the URL as read is kept');
        $this->assertSame([$p->id], $store->forLocator('/client/cases/{case}/journey', 'client')->pluck('id')->all(), 'a walk\'s goto finds the readings');
        $this->assertCount(2, $store->forLocator('/client/cases/{case}/journey'));
        $this->assertSame('/client/cases/{}/journey', ResourceStore::pattern('page', '/client/cases/01a243aa-ec9a-7391-861c-983980c6a2bf/journey?x=1'));
    }

    public function test_code_chunks_fit_keep_whole_lines_overlap_and_are_stable(): void
    {
        $r = (new ResourceStore)->put('source', 'frontend/src/Big.tsx', $this->code(2000));
        $chunker = new Chunker;
        $chunks = $chunker->chunks($r, 4000);

        $this->assertGreaterThan(5, count($chunks));
        foreach ($chunks as $c) {
            $this->assertLessThanOrEqual(4000, $c->tokens);
            $this->assertSame(count($chunks), $c->of);
            foreach (explode("\n", $c->text) as $line) {
                $this->assertMatchesRegularExpression("/^\d+: const line\d+ = 'value number \d+ of the component';$/", $line, 'never cut mid-line');
            }
        }
        $this->assertSame(1, $chunks[0]->fromLine);
        $this->assertSame(2000, end($chunks)->toLine, 'every line is in a chunk');
        $this->assertStringStartsWith(($chunks[1]->fromLine - 20).': ', $chunks[1]->text, 'the last 20 lines repeat');
        $this->assertEquals($chunks, $chunker->chunks($r, 4000), 'the same chunks every time');
    }

    public function test_a_page_chunks_by_section_and_carries_the_heading_on(): void
    {
        $rows = array_map(fn ($n) => "Row {$n}: Maria Garcia, Spousal Sponsorship, intake, waiting on documents", range(1, 500));
        $body = json_encode(['look' => ['headings' => ['Cases'], 'texts' => $rows, 'buttons' => ['Export']]]);
        $r = (new ResourceStore)->put('page', '/admin/cases', $body, 'admin');
        $chunks = (new Chunker)->chunks($r, 3000);

        $this->assertGreaterThan(3, count($chunks));
        $all = implode("\n", array_map(fn ($c) => $c->text, $chunks));
        $this->assertStringContainsString('Row 500:', $all, 'every row is read');
        $this->assertStringContainsString('## look.texts (continued)', $chunks[1]->text);
        $this->assertStringContainsString('look.buttons', end($chunks)->text);
    }

    public function test_search_finds_exact_words_with_their_line_and_chunk(): void
    {
        $store = new ResourceStore;
        $r = $store->put('source', 'frontend/src/OtpInput.tsx', "a\n<input aria-label={`OTP digit \${index + 1}`} />\nb");
        $search = new ResourceSearch($store);

        $hits = $search->find($r->handle(), 'otp   DIGIT', null, 1000);
        $this->assertSame(2, $hits[0]['line']);
        $this->assertSame(1, $hits[0]['chunk']);
        $this->assertSame([], $search->find($r->id, 'otp digits'), 'never fuzzy');
        $this->assertTrue($search->quoted($r->handle(), 'OTP digit', 2));
        $this->assertFalse($search->quoted($r->handle(), 'OTP digit', 3));
        $this->assertSame('OTP digit ${index + 1}', collect($r->toc)->firstWhere('kind', 'aria-label')['name']);
    }

    public function test_a_knowledge_entry_is_a_text_resource_with_its_headings(): void
    {
        $r = (new ResourceStore)->put('knowledge', 'admin.porter_walkthrough_demos', "# Demos\n\nWhere demos live.\n\n## Sharing\n\nCopy the link.");
        $chunks = (new Chunker)->chunks($r, 1000);

        $this->assertSame("knowledge #{$r->id}", $r->handle());
        $this->assertSame($r->id, ResourceStore::numberOf("knowledge #{$r->id}"));
        $this->assertSame(['Demos', 'Sharing'], array_column($r->toc, 'name'));
        $this->assertSame(1, count($chunks));
        $this->assertStringContainsString('7: Copy the link.', $chunks[0]->text);
        $this->assertTrue((new ResourceSearch(new ResourceStore))->quoted($r->handle(), 'copy the link', 7));
    }

    public function test_read_in_full_is_known_from_what_was_served(): void
    {
        $r = (new ResourceStore)->put('source', 'frontend/src/Big.tsx', $this->code(600));
        $chunks = (new Chunker)->chunks($r, 3000);
        $reads = new ResourceReads;

        $this->assertNull($reads->missing($r->id, 's1', 'writer'));
        $reads->served($r, 's1', 'writer', $chunks[0]);
        $this->assertSame(range(2, count($chunks)), $reads->missing($r->id, 's1', 'writer'));
        foreach (array_slice($chunks, 1) as $c) {
            $reads->served($r, 's1', 'writer', $c);
        }
        $this->assertTrue($reads->readInFull($r->id, 's1', 'writer'));
        $this->assertFalse($reads->readInFull($r->id, 's1', 'judge'), 'each reader reads for itself');
        $this->assertSame(QaResource::SOURCE, $r->kind);
    }
}
