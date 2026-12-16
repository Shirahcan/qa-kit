<?php

namespace Shirahcan\QaKit\Documents;

/**
 * The groups a kind of test document sits in within its audience (v0.61.0, Portify owner 2026-12-16: documents offered
 * "properly grouped and ordered instead of ... an overwhelming continuous list"). These are DEFAULTS, written once into
 * a row that has no category; an admin changes a kind's category on the product's Test documents page, no deploy.
 *
 * The list of categories, in the order a tester meets them, is also the ONE place a product reads their labels from.
 */
final class DocumentCategories
{
    /** key => label, in order. */
    public const LABELS = [
        'identity' => 'Identity and civil status',
        'family' => 'Family and relationship',
        'study' => 'Study and language',
        'work' => 'Work',
        'money' => 'Money and finances',
        'travel_health' => 'Travel, medical and biometrics',
        'immigration' => 'Forms and status',
        'licensing' => 'Licensing and insurance',
        'payment' => 'Payment details',
        'company' => 'The company',
        'payroll' => 'Payroll and tax',
        'lmia' => 'LMIA',
        'request' => 'Requests and instructions',
        'decision' => 'Decisions',
        'receipt' => 'Receipts and acknowledgements',
        'agreement' => 'Agreements',
    ];

    /** kind => category, for qa-kit's and Portify's default kinds. A kind not listed stays uncategorised ("Other"). */
    public const DEFAULTS = [
        // A client's
        'passport' => 'identity', 'passport_stamped_pages' => 'identity', 'national_id' => 'identity', 'birth_certificate' => 'identity',
        'digital_photo' => 'identity', 'sponsor_government_id' => 'identity', 'proof_of_address' => 'identity', 'police_certificate' => 'identity',
        'marriage_certificate' => 'family', 'divorce_certificate' => 'family', 'relationship_evidence' => 'family',
        'invitation_letter' => 'family', 'statutory_declaration' => 'family',
        'transcript' => 'study', 'degree_certificate' => 'study', 'eca_report' => 'study', 'confirmation_of_enrolment' => 'study',
        'letter_of_acceptance' => 'study', 'provincial_attestation_letter' => 'study', 'caq' => 'study', 'language_test' => 'study',
        'cv' => 'work', 'employment_contract' => 'work', 'employment_letter' => 'work', 'offer_of_employment' => 'work', 'professional_licence' => 'work',
        'bank_statement' => 'money', 'bank_reference_letter' => 'money', 'financial_support_letter' => 'money', 'gic_certificate' => 'money',
        'notice_of_assessment' => 'money', 'payslip' => 'money', 't4_slip' => 'money', 'property_document' => 'money', 'tuition_receipt' => 'money',
        'travel_history' => 'travel_health', 'travel_itinerary' => 'travel_health', 'medical_exam_result' => 'travel_health',
        'biometrics_confirmation' => 'travel_health',
        'imm_form' => 'immigration', 'status_document' => 'immigration', 'personal_statement' => 'immigration',
        // A consultant's
        'cicc_proof' => 'licensing', 'government_id' => 'licensing', 'eo_insurance' => 'licensing', 'void_cheque' => 'payment',
        // An employer's
        'articles_of_incorporation' => 'company', 'business_licence' => 'company', 'certificate_of_incorporation' => 'company',
        'cra_business_number' => 'company', 'pd7a' => 'payroll', 't4_summary' => 'payroll',
        'lmia_decision_letter' => 'lmia', 'lmia_submission_confirmation' => 'lmia',
        // From government offices
        'biometrics_instruction_letter' => 'request', 'medical_exam_request' => 'request', 'passport_request' => 'request',
        'procedural_fairness_letter' => 'request', 'additional_document_request' => 'request',
        'copr' => 'decision', 'decision_letter' => 'decision', 'permit' => 'decision', 'provincial_nomination' => 'decision',
        'refusal_letter' => 'decision',
        'acknowledgement_of_receipt' => 'receipt', 'fee_receipt' => 'receipt',
        // A referral partner's
        'partner_agreement' => 'agreement',
    ];

    public static function forKind(string $kind): ?string
    {
        return self::DEFAULTS[$kind] ?? null;
    }

    public static function isKnown(?string $category): bool
    {
        return $category === null || isset(self::LABELS[$category]);
    }

    /** @return list<array{key: string, label: string}> */
    public static function list(): array
    {
        return array_map(fn ($k, $l) => ['key' => $k, 'label' => $l], array_keys(self::LABELS), array_values(self::LABELS));
    }
}
