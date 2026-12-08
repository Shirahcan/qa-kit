<?php

namespace Shirahcan\QaKit\Documents;

use Shirahcan\QaKit\Models\QaDocumentTemplate;

/**
 * A test document's content, before any rendering (roadmap Part C): each field's value resolved from the test person,
 * the tester's overrides and the template, the passport's machine-readable zone, and the variant to exercise. The
 * product renders it (PDF, image) with its own tools; the content is the same everywhere.
 *
 * Variants: DATA ones change what the document says (`expired`, `name_mismatch`); VISUAL ones change how it looks and
 * are applied by the renderer (`blurred`, `rotated`, `low_resolution`, `cropped`).
 */
final class DocumentLayout
{
    public const STAMP = 'TEST DOCUMENT - generated for software testing, not a real record';

    /**
     * v0.53.0: `unsigned` (the signature and signing date left blank: a form or agreement nobody signed) and `outdated`
     * (every date but a birth date moved back a year: a statement or certificate too old to rely on).
     */
    public const DATA_VARIANTS = ['expired', 'name_mismatch', 'unsigned', 'outdated'];

    /** Field names that hold an end of validity, for `expired`. */
    private const EXPIRY = '/(expiry|expires|valid_until|valid_to)/';

    /** Field names that are a signature or its date, for `unsigned`. */
    private const SIGNATURE = '/^(signed_by|signature|date_signed|signed_on)$/';

    public const VISUAL_VARIANTS = ['blurred', 'rotated', 'low_resolution', 'cropped'];

    /**
     * @param  array<string, string|null>  $person  name, surname, given_names, date_of_birth (Y-m-d), nationality (3 letters), sex
     * @param  array<string, string>  $overrides  field name => value, from the tester
     * @param  list<string>  $missing  field names left blank (v0.53.0): a document missing what a reader needs
     * @return array{kind: string, title: string, stamp: string, fields: list<array{name: string, label: string, value: string}>, mrz: array{0: string, 1: string}|null, photo: bool, visual: string|null, variant: string|null, body: string|null, issuer: string|null, signed: bool}
     */
    public static function build(QaDocumentTemplate $template, array $person, array $overrides = [], ?string $variant = null, array $missing = []): array
    {
        $names = array_map(fn ($f) => (string) $f['name'], (array) $template->fields);
        foreach ($missing as $m) {
            if (! in_array($m, $names, true)) {
                throw new \InvalidArgumentException('"'.$m.'" is not a field of '.$template->title.'. Its fields are: '.implode(', ', $names).'.');
            }
        }
        if ($variant !== null && ! in_array($variant, [...self::DATA_VARIANTS, ...self::VISUAL_VARIANTS], true)) {
            throw new \InvalidArgumentException('"'.$variant.'" is not a variant. Choose one of: '.implode(', ', [...self::DATA_VARIANTS, ...self::VISUAL_VARIANTS]).'.');
        }
        $person = self::person($person);
        if ($variant === 'name_mismatch') {
            // Another person's name on this person's document: the reader's cross-check against the case must catch it.
            $person = ['name' => 'Morgan Different', 'surname' => 'Different', 'given_names' => 'Morgan'] + $person;
        }
        $seed = crc32($template->kind.'|'.($person['name'] ?? ''));

        $values = [];
        foreach ((array) $template->fields as $field) {
            $name = (string) $field['name'];
            $values[$name] = array_key_exists($name, $overrides) ? (string) $overrides[$name] : self::resolve($field, $person, $seed);
        }
        if ($variant === 'expired') {
            foreach ($values as $name => $v) {
                if (preg_match(self::EXPIRY, $name)) {
                    $values[$name] = date('Y-m-d', strtotime('-30 days'));
                }
            }
        }
        if ($variant === 'outdated') {
            foreach ($values as $name => $v) {
                if ($name !== 'date_of_birth' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $v)) {
                    $values[$name] = date('Y-m-d', strtotime($v.' -1 year'));
                }
            }
        }
        if ($variant === 'unsigned') {
            foreach ($values as $name => $v) {
                if (preg_match(self::SIGNATURE, $name)) {
                    $values[$name] = '';
                }
            }
        }
        foreach ($missing as $m) {
            $values[$m] = '';
        }

        $fields = [];
        foreach ((array) $template->fields as $field) {
            $fields[] = ['name' => (string) $field['name'], 'label' => (string) $field['label'], 'value' => $values[$field['name']]];
        }
        // A letter's paragraphs, each {field} replaced by its value (a blank field reads as a blank line to fill).
        $body = trim((string) ($template->body ?? '')) === '' ? null
            : (string) preg_replace_callback('/\{([a-z][a-z0-9_]*)\}/', fn ($m) => array_key_exists($m[1], $values)
                ? ($values[$m[1]] !== '' ? $values[$m[1]] : '________') : $m[0], (string) $template->body);

        return [
            'kind' => $template->kind, 'title' => $template->title, 'stamp' => self::STAMP, 'fields' => $fields,
            'mrz' => $template->has_mrz ? self::mrz($values) : null, 'photo' => (bool) $template->has_photo,
            'visual' => in_array($variant, self::VISUAL_VARIANTS, true) ? $variant : null, 'variant' => $variant,
            'body' => $body, 'issuer' => $template->issuer ?? null,
            // Whether it carries a signature: a template with a signature field, and that field filled.
            'signed' => array_reduce(array_keys($values), fn ($c, $n) => $c || (preg_match(self::SIGNATURE, $n) && $values[$n] !== ''), false),
        ];
    }

    /** @param  array<string, string|null>  $p */
    private static function person(array $p): array
    {
        $name = trim((string) ($p['name'] ?? ''));
        $parts = preg_split('/\s+/', $name) ?: [];
        $p['surname'] = ($p['surname'] ?? null) ?: (count($parts) > 1 ? (string) end($parts) : $name);
        $p['given_names'] = ($p['given_names'] ?? null) ?: (count($parts) > 1 ? implode(' ', array_slice($parts, 0, -1)) : '');

        return array_filter($p, fn ($v) => $v !== null && $v !== '');
    }

    /** @param  array{name: string, source: string, default?: string}  $field */
    private static function resolve(array $field, array $person, int $seed): string
    {
        $source = (string) $field['source'];
        $default = (string) ($field['default'] ?? '');

        return match (true) {
            str_starts_with($source, 'person.') => (string) ($person[substr($source, 7)] ?? $default),
            str_starts_with($source, 'date:') => date('Y-m-d', strtotime(substr($source, 5)) ?: time()),
            str_starts_with($source, 'generated:') => self::generated(substr($source, 10), $seed + crc32((string) $field['name'])),
            default => $default,
        };
    }

    /** Stable for the same person and kind, so a document made twice says the same thing. */
    private static function generated(string $shape, int $seed): string
    {
        mt_srand($seed);
        $length = (int) preg_replace('/\D/', '', $shape) ?: 9;
        $alphabet = str_starts_with($shape, 'digits') ? '0123456789' : 'ABCDEFGHJKLMNPRSTUVWXYZ0123456789';
        $out = '';
        for ($i = 0; $i < $length; $i++) {
            $out .= $alphabet[mt_rand(0, strlen($alphabet) - 1)];
        }
        mt_srand();

        return $out;
    }

    /** @param  array<string, string>  $v */
    private static function mrz(array $v): array
    {
        $nationality = strtoupper(substr((string) ($v['nationality'] ?? 'UTO'), 0, 3)) ?: 'UTO';

        return Mrz::td3($nationality, (string) ($v['surname'] ?? ''), (string) ($v['given_names'] ?? ''), (string) ($v['passport_number'] ?? ''),
            $nationality, (string) ($v['date_of_birth'] ?? ''), (string) ($v['sex'] ?? 'X'), (string) ($v['date_of_expiry'] ?? ''));
    }
}
