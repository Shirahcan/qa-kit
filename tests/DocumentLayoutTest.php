<?php

namespace Shirahcan\QaKit\Tests;

use Shirahcan\QaKit\Documents\DocumentLayout;
use Shirahcan\QaKit\Documents\Mrz;
use Shirahcan\QaKit\Models\QaDocumentTemplate;

class DocumentLayoutTest extends RegisterTestCase
{
    private const FEMI = ['name' => 'Femi Okonkwo', 'date_of_birth' => '1990-01-31', 'nationality' => 'NGA', 'sex' => 'M'];

    private function value(array $layout, string $name): string
    {
        foreach ($layout['fields'] as $f) {
            if ($f['name'] === $name) {
                return $f['value'];
            }
        }
        $this->fail("No field {$name}");
    }

    public function test_defaults_are_added_once_and_never_over_an_admin_edit(): void
    {
        $this->assertSame(6, QaDocumentTemplate::ensureDefaults());
        QaDocumentTemplate::forKind('bank_statement')->update(['title' => 'Edited by an admin']);

        $this->assertSame(0, QaDocumentTemplate::ensureDefaults());
        $this->assertSame('Edited by an admin', QaDocumentTemplate::forKind('bank_statement')->title);
    }

    public function test_a_passport_is_the_persons_own_with_a_valid_machine_readable_zone(): void
    {
        QaDocumentTemplate::ensureDefaults();
        $layout = DocumentLayout::build(QaDocumentTemplate::forKind('passport'), self::FEMI);

        $this->assertSame(['Okonkwo', 'Femi', 'NGA'], [$this->value($layout, 'surname'), $this->value($layout, 'given_names'), $this->value($layout, 'nationality')]);
        [$l1, $l2] = $layout['mrz'];
        $this->assertStringStartsWith('P<NGAOKONKWO<<FEMI<', $l1);
        $number = substr($l2, 0, 9);
        $this->assertSame($this->value($layout, 'passport_number'), rtrim($number, '<'));
        $this->assertSame(Mrz::checkDigit($number), $l2[9]);
        $this->assertTrue($layout['photo']);
        $this->assertStringContainsString('TEST DOCUMENT', $layout['stamp']);

        // The same person and kind give the same number: a document made twice says the same thing.
        $this->assertSame($this->value($layout, 'passport_number'), $this->value(DocumentLayout::build(QaDocumentTemplate::forKind('passport'), self::FEMI), 'passport_number'));
    }

    public function test_an_eo_insurance_certificate_names_the_consultant_and_a_current_policy(): void
    {
        QaDocumentTemplate::ensureDefaults();
        $layout = DocumentLayout::build(QaDocumentTemplate::forKind('eo_insurance'), self::FEMI);

        $this->assertStringContainsString('Femi', $this->value($layout, 'insured'));
        $this->assertSame(12, strlen($this->value($layout, 'policy_number')));
        $this->assertGreaterThan(date('Y-m-d'), $this->value($layout, 'expiry_date'));
        $this->assertFalse($layout['photo']);
    }

    public function test_overrides_and_variants(): void
    {
        QaDocumentTemplate::ensureDefaults();
        $statement = DocumentLayout::build(QaDocumentTemplate::forKind('bank_statement'), self::FEMI, ['closing_balance' => 'CA$12,000.00']);
        $this->assertSame('CA$12,000.00', $this->value($statement, 'closing_balance'));
        $this->assertSame('Femi Okonkwo', $this->value($statement, 'account_holder'));

        $expired = DocumentLayout::build(QaDocumentTemplate::forKind('passport'), self::FEMI, [], 'expired');
        $this->assertLessThan(time(), strtotime($this->value($expired, 'date_of_expiry')));
        $this->assertSame('Okonkwo', $this->value($expired, 'surname'));

        $mismatch = DocumentLayout::build(QaDocumentTemplate::forKind('passport'), self::FEMI, [], 'name_mismatch');
        $this->assertSame('Different', $this->value($mismatch, 'surname'));
        $this->assertSame('1990-01-31', $this->value($mismatch, 'date_of_birth'), 'only the name changes');

        $this->assertSame('blurred', DocumentLayout::build(QaDocumentTemplate::forKind('passport'), self::FEMI, [], 'blurred')['visual']);
        $this->expectException(\InvalidArgumentException::class);
        DocumentLayout::build(QaDocumentTemplate::forKind('passport'), self::FEMI, [], 'forged');
    }
}
