<?php

namespace Shirahcan\QaKit\Documents;

/**
 * The machine-readable zone of a passport (ICAO Doc 9303 Part 4, TD3: two lines of 44 characters), with VALID check
 * digits, so a test passport exercises the product's real parsing (roadmap Part C). Test documents only: the issuing
 * state is whatever the test person's record says, and the document itself is always stamped as a test.
 */
final class Mrz
{
    private const WEIGHTS = [7, 3, 1];

    /** ICAO 9303 Part 3: weights 7, 3, 1 repeating; 0-9 as themselves, A-Z as 10-35, the filler `<` as 0. */
    public static function checkDigit(string $field): string
    {
        $sum = 0;
        foreach (str_split(strtoupper($field)) as $i => $c) {
            $value = match (true) {
                ctype_digit($c) => (int) $c,
                $c >= 'A' && $c <= 'Z' => ord($c) - 55,
                default => 0,
            };
            $sum += $value * self::WEIGHTS[$i % 3];
        }

        return (string) ($sum % 10);
    }

    /**
     * The two TD3 lines.
     *
     * @param  string  $issuer  three-letter issuing state code (ICAO 9303 Part 3; e.g. CAN, NGA, UTO)
     * @param  string  $dob  Y-m-d
     * @param  string  $expiry  Y-m-d
     * @param  string  $sex  M, F or X (X is written `<`)
     * @return array{0: string, 1: string}
     */
    public static function td3(string $issuer, string $surname, string $givenNames, string $number, string $nationality, string $dob, string $sex, string $expiry, string $personal = ''): array
    {
        $names = self::name($surname).'<<'.implode('<', array_filter(array_map(self::name(...), preg_split('/\s+/', trim($givenNames)) ?: [])));
        $line1 = self::fit('P<'.self::code($issuer).$names, 44);

        $num = self::fit(self::clean($number), 9);
        $birth = self::date($dob);
        $exp = self::date($expiry);
        $pers = self::fit(self::clean($personal), 14);
        $persDigit = trim($personal) === '' ? '<' : self::checkDigit($pers);
        $sexChar = in_array(strtoupper($sex), ['M', 'F'], true) ? strtoupper($sex) : '<';

        $composite = $num.self::checkDigit($num).$birth.self::checkDigit($birth).$exp.self::checkDigit($exp).$pers.$persDigit;
        $line2 = $num.self::checkDigit($num).self::code($nationality).$birth.self::checkDigit($birth).$sexChar
            .$exp.self::checkDigit($exp).$pers.$persDigit.self::checkDigit($composite);

        return [$line1, $line2];
    }

    /** A name in MRZ characters: accents stripped, anything not A-Z becomes the filler. */
    private static function name(string $s): string
    {
        $ascii = iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $s);
        // ICAO 9303 drops apostrophes (O'Brien is OBRIEN); some iconv builds also write é as 'e, so the marks go too.
        $ascii = strtoupper(str_replace(["'", '`', '^', '~', '"'], '', $ascii === false ? $s : $ascii));

        return trim((string) preg_replace('/[^A-Z]+/', '<', $ascii), '<');
    }

    private static function clean(string $s): string
    {
        return (string) preg_replace('/[^A-Z0-9]/', '<', strtoupper($s));
    }

    private static function code(string $s): string
    {
        return self::fit(self::clean($s), 3);
    }

    /** YYMMDD. */
    private static function date(string $ymd): string
    {
        $t = strtotime($ymd);

        return $t === false ? '<<<<<<' : date('ymd', $t);
    }

    private static function fit(string $s, int $length): string
    {
        return str_pad(substr($s, 0, $length), $length, '<');
    }
}
