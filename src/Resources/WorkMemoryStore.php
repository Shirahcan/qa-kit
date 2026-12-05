<?php

namespace Shirahcan\QaKit\Resources;

use Illuminate\Support\Facades\DB;

/**
 * Every version of a reader's working memory in a session (plan porter-resource-memory 8a). The memory itself is
 * pml-kit's WorkMemory as an array; this store only keeps it, so qa-kit needs no engine. A reader is `writer` or a
 * judge's own name (`judge:3` for the judge of part 3): readers never share a memory.
 */
class WorkMemoryStore
{
    /** @return array{version: int, memory: array<string, mixed>, refused: list<string>}|null the latest, null when none */
    public function latest(string $sessionId, string $reader): ?array
    {
        $row = DB::table('qa_work_memories')->where('session_id', $sessionId)->where('reader', $reader)->orderByDesc('version')->first();

        return $row === null ? null : ['version' => (int) $row->version, 'memory' => (array) json_decode((string) $row->memory, true),
            'refused' => array_values((array) json_decode((string) ($row->refused ?? '[]'), true))];
    }

    /** Keeps a version; saving the same version twice keeps the first (a retried turn never forks the history). */
    public function save(string $sessionId, string $reader, int $version, array $memory, array $refused): void
    {
        DB::table('qa_work_memories')->insertOrIgnore(['session_id' => $sessionId, 'reader' => $reader, 'version' => $version,
            'memory' => json_encode($memory, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
            'refused' => json_encode(array_values($refused), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), 'created_at' => now()]);
    }

    /** @return list<array{version: int, memory: array<string, mixed>, refused: list<string>, at: ?string}> oldest first */
    public function history(string $sessionId, string $reader): array
    {
        return DB::table('qa_work_memories')->where('session_id', $sessionId)->where('reader', $reader)->orderBy('version')->get()
            ->map(fn ($r) => ['version' => (int) $r->version, 'memory' => (array) json_decode((string) $r->memory, true),
                'refused' => array_values((array) json_decode((string) ($r->refused ?? '[]'), true)), 'at' => $r->created_at])->all();
    }
}
