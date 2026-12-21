<?php

namespace Shirahcan\QaKit\Tests;

use PHPUnit\Framework\TestCase;
use Shirahcan\QaKit\Bwl\AuditRubric;

/**
 * The judge's BWL rubrics (owner 2026-12-06: the judge's prompts generalised for every mode). The walk rubric carries
 * the walk rules the prompts had, so walk audits judge as before; the assist rubric judges against code records.
 */
class AuditRubricTest extends TestCase
{
    public function test_the_walk_rubric_keeps_every_walk_rule_the_prompts_had(): void
    {
        $walk = AuditRubric::walk();
        foreach ([
            'A line is supported ONLY with a citation quoted from EVIDENCE',
            '`wait_for delay` is supported only when',
            'A `within=` on a `wait_for` is supported only when',
            'advancing past the step pays it',
            '`expect not console_errors` claims nothing about the code',
            'an admin holds every permission',
            'a SERVER walk reads no page',
            'does NOT test the check',
        ] as $rule) {
            $this->assertStringContainsString($rule, $walk);
        }
    }

    public function test_the_assist_rubric_judges_against_code_records_and_the_first_step_left_to_the_person(): void
    {
        $assist = AuditRubric::assist();
        $this->assertStringContainsString('CODE record', $assist);
        $this->assertStringContainsString('first step left to the person', $assist);
        $this->assertStringContainsString('DOES IT DO ITS JOB', $assist);
    }
}
