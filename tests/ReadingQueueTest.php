<?php

namespace Shirahcan\QaKit\Tests;

use Shirahcan\QaKit\Resources\ReadingQueue;
use Shirahcan\QaKit\Resources\ResourceReads;
use Shirahcan\QaKit\Resources\ResourceStore;
use Shirahcan\QaKit\Resources\WorkMemoryStore;

/** Reading in full, chunk by chunk, and memory versions (plan porter-resource-memory 8a). */
class ReadingQueueTest extends RegisterTestCase
{
    private const SESSION = '01a2b3c4-0000-7000-8000-000000000001';

    private function code(int $lines): string
    {
        return implode("\n", array_map(fn ($i) => "const line{$i} = 'value number {$i} of the file';", range(1, $lines)));
    }

    public function test_a_queued_resource_is_served_to_its_last_chunk_then_counts_as_read_in_full(): void
    {
        $store = new ResourceStore;
        $r = $store->put('source', 'frontend/src/app/verify-otp/page.tsx', $this->code(400));
        $q = new ReadingQueue($store);

        $this->assertTrue($q->enqueue($r, self::SESSION, 'writer', 1000, 'the code page'));
        $this->assertFalse($q->enqueue($r, self::SESSION, 'writer', 1000), 'already queued');
        $served = [];
        while (($next = $q->next(self::SESSION, 'writer')) !== null) {
            $q->served($next, self::SESSION, 'writer');
            $q->served($next, self::SESSION, 'writer'); // a retried turn changes nothing
            $served[] = $next['chunk'];
            $this->assertSame('the code page', $next['about']);
        }

        $this->assertGreaterThan(1, count($served));
        $this->assertSame(range(1, count($served)), $served);
        $this->assertTrue((new ResourceReads)->readInFull($r->id, self::SESSION, 'writer'));
        $this->assertFalse((new ResourceReads)->readInFull($r->id, self::SESSION, 'judge:1'), 'readers are separate');
        $this->assertFalse($q->enqueue($r, self::SESSION, 'writer', 1000), 'read in full already');
        $this->assertTrue($q->enqueue($r, self::SESSION, 'writer', 1000, null, true), 'asked to read it again');
        $this->assertTrue($q->pending(self::SESSION, 'writer'));
    }

    public function test_memory_versions_are_kept_and_a_retried_version_never_forks(): void
    {
        $m = new WorkMemoryStore;
        $this->assertNull($m->latest(self::SESSION, 'writer'));

        $m->save(self::SESSION, 'writer', 1, ['facts' => [['id' => 'F1']]], []);
        $m->save(self::SESSION, 'writer', 1, ['facts' => []], ['ignored']);
        $m->save(self::SESSION, 'writer', 2, ['facts' => [['id' => 'F1'], ['id' => 'F2']]], ['delta 1: no']);

        $this->assertSame(2, $m->latest(self::SESSION, 'writer')['version']);
        $this->assertSame(['delta 1: no'], $m->latest(self::SESSION, 'writer')['refused']);
        $this->assertSame([['id' => 'F1']], $m->history(self::SESSION, 'writer')[0]['memory']['facts']);
        $this->assertNull($m->latest(self::SESSION, 'judge:1'));
    }
}
