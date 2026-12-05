<?php

namespace Shirahcan\QaKit\Resources;

/**
 * A resource's table of contents, deterministic (no AI): what it holds and on which line, so a reader knows where to go
 * back to (find / read again) instead of hoping it noted everything the first time.
 *
 * - A page: each group (headings, fields, buttons, links, ...) with its first line and item count.
 * - Code: imports, exported names, functions and components, and the labels a screen names (aria-label, label,
 *   placeholder, title), each with its line.
 */
class Toc
{
    /** @return list<array{line: int, kind: string, name: string, items?: int}> */
    public static function of(QaResource $resource): array
    {
        $lines = $resource->lines();
        $out = [];
        if ($resource->kind !== QaResource::SOURCE && ($lines[0]['section'] ?? null) === null) {
            // A text body (a knowledge entry): its Markdown headings.
            foreach ($lines as $l) {
                if (preg_match('/^(#{1,6})\s+(.+)$/', $l['text'], $m) === 1) {
                    $out[] = ['line' => $l['line'], 'kind' => 'h'.strlen($m[1]), 'name' => trim($m[2])];
                }
            }

            return $out;
        }
        if ($resource->kind !== QaResource::SOURCE) {
            foreach ($lines as $i => $l) {
                if (str_starts_with($l['text'], '## ')) {
                    $items = 0;
                    for ($j = $i + 1; $j < count($lines) && ! str_starts_with($lines[$j]['text'], '## '); $j++) {
                        $items++;
                    }
                    $out[] = ['line' => $l['line'], 'kind' => 'section', 'name' => (string) $l['section'], 'items' => $items];
                }
            }

            return $out;
        }
        $patterns = [
            'import' => '/^\s*(?:import\s.+?from\s+[\'"]([^\'"]+)[\'"]|use\s+([A-Za-z0-9_\\\\]+);)/',
            'export' => '/^\s*export\s+(?:default\s+)?(?:async\s+)?(?:function|const|class|interface|type)\s+([A-Za-z0-9_]+)/',
            'function' => '/^\s*(?:public|private|protected)?\s*(?:static\s+)?(?:async\s+)?function\s+([A-Za-z0-9_]+)\s*\(/',
            'component' => '/^\s*(?:const|let)\s+([A-Z][A-Za-z0-9_]*)\s*=\s*(?:\(|async|React\.|forwardRef|memo)/',
            'class' => '/^\s*(?:final\s+|abstract\s+)?class\s+([A-Za-z0-9_]+)/',
        ];
        foreach ($lines as $l) {
            foreach ($patterns as $kind => $re) {
                if (preg_match($re, $l['text'], $m) === 1) {
                    $out[] = ['line' => $l['line'], 'kind' => $kind, 'name' => (string) ($m[1] !== '' ? $m[1] : ($m[2] ?? ''))];
                }
            }
            if (preg_match_all('/\b(aria-label|label|placeholder|title)=(?:"([^"]+)"|\{\s*[`\'"]([^`\'"]+)[`\'"]\s*\})/', $l['text'], $mm, PREG_SET_ORDER) > 0) {
                foreach ($mm as $m) {
                    $out[] = ['line' => $l['line'], 'kind' => $m[1], 'name' => (string) (($m[2] ?? '') !== '' ? $m[2] : ($m[3] ?? ''))];
                }
            }
        }

        return $out;
    }
}
