<?php

namespace Shirahcan\QaKit\Resources;

use Illuminate\Support\Facades\DB;

/**
 * The resources a reader must read in full, in the order they were asked for (plan porter-resource-memory 8a, owner
 * 2026-12-05: "Porter sequentially [reads] all chunks belonging to code/page ID"). A read once queued is served chunk
 * by chunk to its last; each served chunk is recorded in the read ledger ({@see ResourceReads}), so "read in full" is
 * known from what was served, never from what the reader says.
 */
class ReadingQueue
{
    public function __construct(private ResourceStore $store, private Chunker $chunker = new Chunker, private ResourceReads $reads = new ResourceReads) {}

    /**
     * Queues a resource. Already queued and unfinished: nothing changes. Already read in full by this reader: queued
     * again only when $again (the reader asked to read it again by its handle).
     *
     * @return bool whether it was queued
     */
    public function enqueue(QaResource $resource, string $sessionId, string $reader, int $chunkTokens, ?string $about = null, bool $again = false): bool
    {
        $open = DB::table('qa_reading_queue')->where('session_id', $sessionId)->where('reader', $reader)
            ->where('resource_id', $resource->id)->whereNull('done_at')->exists();
        if ($open || (! $again && $this->reads->readInFull($resource->id, $sessionId, $reader))) {
            return false;
        }
        DB::table('qa_reading_queue')->insert(['session_id' => $sessionId, 'reader' => $reader, 'resource_id' => $resource->id,
            'chunk_tokens' => $chunkTokens, 'next_chunk' => 1, 'of' => count($this->chunker->chunks($resource, $chunkTokens)),
            'about' => $about === null ? null : mb_substr($about, 0, 255), 'created_at' => now(), 'updated_at' => now()]);

        return true;
    }

    /**
     * The next chunk this reader must read, or null when its queue is empty.
     *
     * @return array{entry: int, handle: string, chunk: int, of: int, from_line: int, to_line: int, sections: list<string>, text: string, about?: string}|null
     */
    public function next(string $sessionId, string $reader): ?array
    {
        while (($row = DB::table('qa_reading_queue')->where('session_id', $sessionId)->where('reader', $reader)->whereNull('done_at')->orderBy('id')->first()) !== null) {
            $resource = $this->store->get((int) $row->resource_id);
            $chunks = $resource === null ? [] : $this->chunker->chunks($resource, (int) $row->chunk_tokens);
            $chunk = $chunks[(int) $row->next_chunk - 1] ?? null;
            if ($chunk === null) {
                // A resource gone or a queue entry past its last chunk: close it and look at the next.
                DB::table('qa_reading_queue')->where('id', $row->id)->update(['done_at' => now(), 'updated_at' => now()]);

                continue;
            }

            return ['entry' => (int) $row->id, 'handle' => $chunk->handle, 'chunk' => $chunk->k, 'of' => $chunk->of,
                'from_line' => $chunk->fromLine, 'to_line' => $chunk->toLine, 'sections' => $chunk->sections, 'text' => $chunk->text]
                + ($row->about !== null ? ['about' => (string) $row->about] : []);
        }

        return null;
    }

    /** Records the chunk as served to the reader and moves its entry on; the entry closes after its last chunk. */
    public function served(array $next, string $sessionId, string $reader): void
    {
        $row = DB::table('qa_reading_queue')->where('id', (int) $next['entry'])->first();
        $resource = $row === null ? null : $this->store->get((int) $row->resource_id);
        if ($row === null || $resource === null || (int) $row->next_chunk !== (int) $next['chunk']) {
            return; // served already (a retried turn)
        }
        $chunk = $this->chunker->chunks($resource, (int) $row->chunk_tokens)[(int) $next['chunk'] - 1] ?? null;
        if ($chunk !== null) {
            $this->reads->served($resource, $sessionId, $reader, $chunk);
        }
        $last = (int) $next['chunk'] >= (int) $next['of'];
        DB::table('qa_reading_queue')->where('id', $row->id)->update(['next_chunk' => (int) $next['chunk'] + 1,
            'done_at' => $last ? now() : null, 'updated_at' => now()]);
    }

    /** Whether this reader still has anything to read. */
    public function pending(string $sessionId, string $reader): bool
    {
        return DB::table('qa_reading_queue')->where('session_id', $sessionId)->where('reader', $reader)->whereNull('done_at')->exists();
    }
}
