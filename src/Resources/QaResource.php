<?php

namespace Shirahcan\QaKit\Resources;

use Illuminate\Database\Eloquent\Model;

/**
 * A resource a work session read (owner 2026-12-05, plan porter-resource-memory): a page capture or a code file, kept
 * verbatim and numbered. Its handle (`page #12`, `source #40`) is how memory, walks and the judge name it; its text is
 * never part of the assistant's memory.
 *
 * @property int $id
 * @property string $kind
 * @property string $locator
 * @property string $pattern
 * @property string|null $audience
 * @property string|null $person
 * @property string|null $state_fingerprint
 * @property string $content_hash
 * @property string $body
 * @property array|null $toc
 * @property int $tokens
 * @property string|null $session_id
 */
class QaResource extends Model
{
    public const PAGE = 'page';

    public const SOURCE = 'source';

    protected $table = 'qa_resources';

    protected $fillable = ['kind', 'locator', 'pattern', 'audience', 'person', 'state_fingerprint', 'content_hash', 'identity_hash', 'body', 'toc', 'tokens', 'session_id'];

    protected $casts = ['toc' => 'array', 'tokens' => 'integer'];

    public function handle(): string
    {
        return "{$this->kind} #{$this->id}";
    }

    /**
     * The resource as numbered lines, each with its section: what chunks, search and quotes all read, so a location
     * means the same thing everywhere. Code: the file's lines. A page: its capture rendered deterministically, one item
     * a line, under a heading per group (`look.buttons`, `look.fields`, `console`).
     *
     * @return list<array{line: int, section: ?string, text: string}>
     */
    public function lines(): array
    {
        $out = [];
        $data = $this->kind === self::SOURCE ? null : json_decode($this->body, true);
        // Code, and any text body (a knowledge entry's Markdown): its own lines. Only a structured capture is rendered.
        if (! is_array($data)) {
            foreach (preg_split('/\r\n|\n|\r/', $this->body) ?: [] as $i => $text) {
                $out[] = ['line' => $i + 1, 'section' => null, 'text' => $text];
            }

            return $out;
        }
        $render = function ($value, string $section) use (&$render, &$out) {
            if (is_array($value) && ! array_is_list($value)) {
                foreach ($value as $k => $v) {
                    $render($v, $section === '' ? (string) $k : "{$section}.{$k}");
                }

                return;
            }
            $out[] = ['line' => 0, 'section' => $section, 'text' => "## {$section}"];
            foreach (is_array($value) ? $value : [$value] as $item) {
                $out[] = ['line' => 0, 'section' => $section, 'text' => is_scalar($item) || $item === null ? (string) $item : json_encode($item, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)];
            }
        };
        $render($data, '');
        foreach ($out as $i => $row) {
            $out[$i]['line'] = $i + 1;
        }

        return $out;
    }
}
