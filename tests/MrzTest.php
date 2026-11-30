<?php

namespace Shirahcan\QaKit\Tests;

use PHPUnit\Framework\TestCase;
use Shirahcan\QaKit\Documents\Mrz;

class MrzTest extends TestCase
{
    /** The specimen in ICAO Doc 9303 Part 4 (Appendix to section 4), line for line. */
    public function test_it_writes_the_icao_specimen_exactly(): void
    {
        [$l1, $l2] = Mrz::td3('UTO', 'Eriksson', 'Anna Maria', 'L898902C3', 'UTO', '1974-08-12', 'F', '2012-04-15', 'ZE184226B');

        $this->assertSame('P<UTOERIKSSON<<ANNA<MARIA<<<<<<<<<<<<<<<<<<<', $l1);
        $this->assertSame('L898902C36UTO7408122F1204159ZE184226B<<<<<10', $l2);
        $this->assertSame([44, 44], [strlen($l1), strlen($l2)]);
    }

    public function test_check_digits_and_names_with_accents_or_hyphens(): void
    {
        $this->assertSame('6', Mrz::checkDigit('L898902C3'));
        $this->assertSame('2', Mrz::checkDigit('740812'));

        [$l1, $l2] = Mrz::td3('CAN', 'Okonkwo-Adé', 'Femi', 'TX123456', 'NGA', '1990-01-31', 'M', '2031-06-30');
        $this->assertStringStartsWith('P<CANOKONKWO<ADE<<FEMI<', $l1);
        $this->assertSame('<', $l2[42], 'no personal number: its check digit is the filler');
        $this->assertSame(44, strlen($l2));
    }
}
