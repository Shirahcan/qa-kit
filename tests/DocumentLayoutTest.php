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

    /** A product's own letter, registered through qa-kit.document_templates (v0.53.0). */
    public static function all(): array
    {
        $f = fn (string $name, string $label, string $source, string $default = '') => compact('name', 'label', 'source', 'default');

        return [
            ['kind' => 'test_letter', 'title' => 'Test letter', 'has_mrz' => false, 'has_photo' => false, 'audience' => 'government',
                'issuer' => 'Test office', 'aliases' => ['Procedural fairness letter'],
                'body' => 'Dear {applicant}, reply by {deadline}.',
                'fields' => [$f('applicant', 'Applicant', 'person.name'), $f('deadline', 'Deadline', 'date:+30 days'),
                    $f('signed_by', 'Signed by', 'literal', 'Test officer'), $f('date_signed', 'Date signed', 'date:-1 day')]],
            ['kind' => 'passport', 'aliases' => ['Data Page', 'bio page']],
        ];
    }

    public function test_a_product_letter_fills_its_body_and_the_new_variants_and_missing_fields_apply(): void
    {
        config(['qa-kit.document_templates' => [self::class]]);
        $this->assertSame(7, QaDocumentTemplate::ensureDefaults());
        $letter = QaDocumentTemplate::forKind('test_letter');

        $layout = DocumentLayout::build($letter, self::FEMI);
        $this->assertSame('Dear Femi Okonkwo, reply by '.date('Y-m-d', strtotime('+30 days')).'.', $layout['body']);
        $this->assertSame('Test office', $layout['issuer']);
        $this->assertTrue($layout['signed']);

        $unsigned = DocumentLayout::build($letter, self::FEMI, [], 'unsigned');
        $this->assertSame('', $this->value($unsigned, 'signed_by'));
        $this->assertFalse($unsigned['signed']);

        $old = DocumentLayout::build($letter, self::FEMI, [], 'outdated');
        $this->assertSame(date('Y-m-d', strtotime($this->value($layout, 'date_signed').' -1 year')), $this->value($old, 'date_signed'));

        $gap = DocumentLayout::build($letter, self::FEMI, [], null, ['deadline']);
        $this->assertSame('', $this->value($gap, 'deadline'));
        $this->assertStringContainsString('reply by ________', $gap['body']);

        // Matching a slot title: the kind's own words, or the longest alias the title holds.
        $this->assertSame('passport', QaDocumentTemplate::forTitle("Spouse's Passport - Data Page")->kind);
        $this->assertSame('test_letter', QaDocumentTemplate::forTitle('Upload the procedural fairness letter')->kind);
        $this->assertSame('bank_statement', QaDocumentTemplate::forTitle('Bank Statements')->kind);
        $this->assertNull(QaDocumentTemplate::forTitle('Something nobody templated'));
        $this->assertNull(QaDocumentTemplate::forTitle('Passportless travel note'), 'whole words only');
        // The product only added aliases to passport: its fields are qa-kit's.
        $this->assertTrue(QaDocumentTemplate::forKind('passport')->has_mrz);

        $this->expectException(\InvalidArgumentException::class);
        DocumentLayout::build($letter, self::FEMI, [], null, ['nonsense']);
    }
}
