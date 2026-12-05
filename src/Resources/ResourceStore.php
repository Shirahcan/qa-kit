<?php

namespace Shirahcan\QaKit\Resources;

use Illuminate\Support\Collection;

/**
 * Puts and finds resources (owner 2026-12-05, plan porter-resource-memory 1b). A resource is identified by what it is
 * (kind, the URL or path, who read it, the state it was in) and by its exact content: the same identity with the same
 * content is the SAME resource (the cache: an unchanged file keeps its number); any change makes a new one, so evidence
 * is always what was actually read.
 */
class ResourceStore
{
    public function __construct(private TokenCounter $counter = new TokenCounter) {}

    public function put(string $kind, string $locator, string $body, ?string $audience = null, ?string $person = null,
        ?string $state = null, ?string $sessionId = null): QaResource
    {
        $contentHash = hash('sha256', $body);
        $identity = hash('sha256', implode("\0", [$kind, $locator, $audience ?? '', $person ?? '', $state ?? '', $contentHash]));
        $existing = QaResource::query()->where('identity_hash', $identity)->first();
        if ($existing !== null) {
            return $existing;
        }
        $resource = new QaResource([
            'kind' => $kind, 'locator' => $locator, 'pattern' => self::pattern($kind, $locator), 'audience' => $audience,
            'person' => $person, 'state_fingerprint' => $state, 'content_hash' => $contentHash, 'identity_hash' => $identity,
            'body' => $body, 'session_id' => $sessionId,
        ]);
        $resource->tokens = $this->counter->count($body);
        $resource->toc = Toc::of($resource);
        $resource->save();

        return $resource;
    }

    public function get(?int $number): ?QaResource
    {
        return $number === null ? null : QaResource::query()->find($number);
    }

    /**
     * Every reading of a URL or path, newest first. `/client/cases/{case}` and `/client/cases/01ab...` are the same page:
     * ids and `{names}` both compare as `{}`.
     *
     * @return Collection<int, QaResource>
     */
    public function forLocator(string $locator, ?string $audience = null, ?string $kind = null): Collection
    {
        $kind ??= str_starts_with($locator, '/') || str_starts_with($locator, 'http') ? QaResource::PAGE : QaResource::SOURCE;

        return QaResource::query()->where('kind', $kind)->where('pattern', self::pattern($kind, $locator))
            ->when($audience !== null, fn ($q) => $q->where('audience', $audience))
            ->orderByDesc('id')->get();
    }

    /**
     * The number a handle names: "<kind> #12" (page, source, knowledge, summary, register, ...), "#12", "12" or 12; null
     * for anything else (a URL, a path).
     */
    public static function numberOf(int|string|null $handle): ?int
    {
        if (is_int($handle)) {
            return $handle > 0 ? $handle : null;
        }

        return preg_match('/^\s*(?:[a-z_]+\s*)?#\s*(\d+)\s*$|^\s*(\d+)\s*$/i', (string) $handle, $m) === 1 ? (int) (($m[1] ?? '') !== '' ? $m[1] : $m[2]) : null;
    }

    /** A page's URL with ids and `{names}` as `{}` (no query string, no host); a path as it is. */
    public static function pattern(string $kind, string $locator): string
    {
        if ($kind === QaResource::SOURCE) {
            return trim(str_replace('\\', '/', $locator), '/');
        }
        $path = (string) (parse_url($locator, PHP_URL_PATH) ?? $locator);
        $segments = array_map(function ($s) {
            return preg_match('/^\{[^}]*\}$|^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$|^\d+$|^[0-9A-HJKMNP-TV-Z]{26}$/i', $s) === 1 ? '{}' : $s;
        }, explode('/', trim($path, '/')));

        return '/'.implode('/', $segments);
    }
}
