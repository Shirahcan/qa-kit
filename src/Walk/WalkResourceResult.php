<?php

namespace Shirahcan\QaKit\Walk;

/**
 * What a make or fetch gives back.
 *
 * - `value`: what `as=<name>` saves ({case} is the case id, {client} the email); null when nothing was made or found.
 * - `data`: a record or a list, saved FLAT under dotted keys so every engine fills `{name.path}` by key
 *   ({@see self::flatten()}): `{inv.amount}`, `{applicants.0.id}`, `{applicants.count}`.
 * - `evidence`: what the audit judge reads (what was made, which events ran, what was reused).
 * - `reason`: why nothing came back, in words a person reads.
 */
final class WalkResourceResult
{
    /**
     * @param  array<string, mixed>|list<mixed>|null  $data
     * @param  array<string, mixed>  $evidence
     */
    public function __construct(
        public readonly ?string $value,
        public readonly array|null $data = null,
        public readonly array $evidence = [],
        public readonly ?string $reason = null,
    ) {}

    public static function nothing(string $reason, array $evidence = []): self
    {
        return new self(null, null, $evidence, $reason);
    }

    /**
     * The saved names this result adds under `$as`: `$as` itself, then every scalar of `data` by dotted path, plus
     * `<as>.count` for a list (and `<as>.last.*` for its last item).
     *
     * @return array<string, string>
     */
    public function saved(string $as): array
    {
        $out = $this->value === null ? [] : [$as => $this->value];
        if ($this->data === null) {
            return $out;
        }
        if (array_is_list($this->data)) {
            $out[$as.'.count'] = (string) count($this->data);
            if ($this->data !== []) {
                $out += self::flatten([$as.'.last' => $this->data[array_key_last($this->data)]]);
            }
        }

        return $out + self::flatten([$as => $this->data]);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, string>
     */
    public static function flatten(array $data, string $prefix = ''): array
    {
        $out = [];
        foreach ($data as $k => $v) {
            $key = $prefix === '' ? (string) $k : $prefix.'.'.$k;
            if (is_array($v)) {
                $out += self::flatten($v, $key);
            } elseif ($v === null) {
                $out[$key] = '';
            } elseif (is_bool($v)) {
                $out[$key] = $v ? 'true' : 'false';
            } elseif (is_scalar($v) || $v instanceof \Stringable) {
                $out[$key] = (string) $v;
            }
        }

        return $out;
    }
}
