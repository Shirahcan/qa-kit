<?php

namespace Shirahcan\QaKit\Documents;

/**
 * The first kinds of test document (roadmap Part C): the documents an immigration file most often carries and a reader
 * most often checks. Data layouts only, never a copy of any real state's or company's design.
 *
 * Field sources: `person.<fact>` (the test person's own record), `date:<relative>` (today moved, e.g. `date:+9 years`),
 * `generated:<shape>` (`alnum9`, `digits10`), or `literal` (the field's default as written).
 */
final class DefaultTemplates
{
    /** @return list<array<string, mixed>> */
    public static function all(): array
    {
        $f = fn (string $name, string $label, string $source, string $default = '') => compact('name', 'label', 'source', 'default');

        return [
            ['kind' => 'passport', 'title' => 'Passport (data page)', 'has_mrz' => true, 'has_photo' => true,
                'description' => 'The data page of a passport, with a machine-readable zone whose check digits are valid.',
                'fields' => [
                    $f('surname', 'Surname', 'person.surname'),
                    $f('given_names', 'Given names', 'person.given_names'),
                    $f('nationality', 'Nationality', 'person.nationality', 'UTO'),
                    $f('date_of_birth', 'Date of birth', 'person.date_of_birth', '1990-01-01'),
                    $f('sex', 'Sex', 'person.sex', 'X'),
                    $f('passport_number', 'Passport number', 'generated:alnum9'),
                    $f('date_of_issue', 'Date of issue', 'date:-1 year'),
                    $f('date_of_expiry', 'Date of expiry', 'date:+9 years'),
                    $f('issuing_authority', 'Authority', 'literal', 'Test issuing authority'),
                ]],
            ['kind' => 'bank_statement', 'title' => 'Bank statement', 'has_mrz' => false, 'has_photo' => false,
                'description' => 'A monthly statement showing the funds a study or visit application relies on.',
                'fields' => [
                    $f('account_holder', 'Account holder', 'person.name'),
                    $f('bank', 'Bank', 'literal', 'Test Savings Bank (specimen)'),
                    $f('account_number', 'Account number', 'generated:digits10'),
                    $f('statement_date', 'Statement date', 'date:-5 days'),
                    $f('opening_balance', 'Opening balance', 'literal', 'CA$43,200.00'),
                    $f('closing_balance', 'Closing balance', 'literal', 'CA$45,000.00'),
                    $f('currency', 'Currency', 'literal', 'CAD'),
                ]],
            ['kind' => 'employment_letter', 'title' => 'Employment letter', 'has_mrz' => false, 'has_photo' => false,
                'description' => 'A letter from an employer confirming a job, its duties, hours and pay.',
                'fields' => [
                    $f('employee', 'Employee', 'person.name'),
                    $f('employer', 'Employer', 'literal', 'Maple Test Industries Ltd.'),
                    $f('position', 'Position', 'literal', 'Software developer'),
                    $f('start_date', 'Employed since', 'date:-3 years'),
                    $f('hours', 'Hours per week', 'literal', '40'),
                    $f('salary', 'Annual salary', 'literal', 'CA$72,000'),
                    $f('signed_by', 'Signed by', 'literal', 'Jordan Test, Human resources manager'),
                ]],
            ['kind' => 'offer_of_employment', 'title' => 'Offer of employment', 'has_mrz' => false, 'has_photo' => false,
                'description' => 'A job offer from a Canadian employer, as an LMIA or work permit file carries it.',
                'fields' => [
                    $f('candidate', 'Candidate', 'person.name'),
                    $f('employer', 'Employer', 'literal', 'Maple Test Industries Ltd.'),
                    $f('position', 'Position', 'literal', 'Software developer'),
                    $f('noc', 'NOC code', 'literal', '21232'),
                    $f('wage', 'Wage', 'literal', 'CA$38.50 per hour'),
                    $f('hours', 'Hours', 'literal', '40 per week'),
                    $f('location', 'Work location', 'literal', 'Toronto, Ontario'),
                    $f('start_date', 'Start date', 'date:+2 months'),
                ]],
            ['kind' => 'language_test', 'title' => 'Language test result', 'has_mrz' => false, 'has_photo' => true,
                'description' => 'A language test result with the four skill scores and an overall score.',
                'fields' => [
                    $f('candidate', 'Candidate', 'person.name'),
                    $f('date_of_birth', 'Date of birth', 'person.date_of_birth', '1990-01-01'),
                    $f('test', 'Test', 'literal', 'General training (test format)'),
                    $f('test_date', 'Test date', 'date:-2 months'),
                    $f('listening', 'Listening', 'literal', '8.0'),
                    $f('reading', 'Reading', 'literal', '7.5'),
                    $f('writing', 'Writing', 'literal', '7.0'),
                    $f('speaking', 'Speaking', 'literal', '7.0'),
                    $f('overall', 'Overall', 'literal', '7.5'),
                    $f('report_number', 'Report number', 'generated:alnum12'),
                ]],
            // A regulated consultant's errors-and-omissions (professional liability) cover, which a consultant's
            // onboarding asks for (Portify phase 08a: a marketplace test consultant's KYC uploads).
            ['kind' => 'eo_insurance', 'title' => 'Professional liability (E&O) insurance certificate', 'has_mrz' => false, 'has_photo' => false,
                'description' => 'A certificate of errors-and-omissions insurance naming the insured professional, the policy and its period.',
                'fields' => [
                    $f('insured', 'Insured', 'person.name'),
                    $f('insurer', 'Insurer', 'literal', 'Test Professional Insurance Co. (specimen)'),
                    $f('policy_number', 'Policy number', 'generated:alnum12'),
                    $f('coverage', 'Coverage', 'literal', 'Errors and omissions, CA$1,000,000 per claim'),
                    $f('effective_date', 'Effective', 'date:-2 months'),
                    $f('expiry_date', 'Expires', 'date:+10 months'),
                    $f('profession', 'Profession', 'literal', 'Regulated immigration consultant'),
                ]],
        ];
    }
}
