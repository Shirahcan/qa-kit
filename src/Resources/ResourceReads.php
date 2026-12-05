<?php

namespace Shirahcan\QaKit\Resources;

/**
 * Which chunks of which resource a reader was served in a session (owner 2026-12-05: "read in full" is a fact the host
 * owns, never the reader's say-so). A resource is read in full by a reader when every chunk 1..N of one chunking of it
 * was served to that reader in that session.
 */
class ResourceReads
{
    public function served(QaResource $resource, string $sessionId, string $reader, Chunk $chunk): void
    {
        QaResourceRead::query()->create(['resource_id' => $resource->id, 'session_id' => $sessionId, 'reader' => $reader,
            'chunk' => $chunk->k, 'of' => $chunk->of, 'chunk_tokens' => $chunk->tokens, 'created_at' => now()]);
    }

    public function readInFull(int $resourceId, string $sessionId, string $reader): bool
    {
        return $this->missing($resourceId, $sessionId, $reader) === [];
    }

    /**
     * The chunks still unread, for the chunking the reader got furthest with; every chunk when nothing was served.
     *
     * @return list<int>|null null when the resource was never served to this reader
     */
    public function missing(int $resourceId, string $sessionId, string $reader): ?array
    {
        $rows = QaResourceRead::query()->where('resource_id', $resourceId)->where('session_id', $sessionId)->where('reader', $reader)->get(['chunk', 'of']);
        if ($rows->isEmpty()) {
            return null;
        }
        $best = null;
        foreach ($rows->groupBy('of') as $of => $group) {
            $missing = array_values(array_diff(range(1, (int) $of), $group->pluck('chunk')->map(fn ($c) => (int) $c)->all()));
            if ($best === null || count($missing) < count($best)) {
                $best = $missing;
            }
        }

        return $best;
    }
}
