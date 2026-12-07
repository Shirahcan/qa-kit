<?php

namespace Shirahcan\QaKit\Tests;

use PHPUnit\Framework\TestCase;
use Shirahcan\QaKit\Bwl\AuditRubric;
use Shirahcan\QaKit\Bwl\Bwl;
use Shirahcan\QaKit\Bwl\BwlAnalyzer;
use Shirahcan\QaKit\Bwl\BwlExpressionFailed;
use Shirahcan\QaKit\Bwl\BwlSpec;

/**
 * BWL arithmetic (v0.47.0, walk audit finding 5): `{= expr }` in any value and `expect value {= ... }`. Compiled once
 * here (the tab is handed the programs), checked for unsaved names like a {name}, taught to the writer and the judge.
 */
class BwlExpressionTest extends TestCase
{
    private const WALK = "save total = \"100.50\"\nsave first = \"40.25\"\n"
        ."type textbox \"Amount\" = \"{= total - first }\"\n"
        ."expect value {= total == first + 60.25 }\n"
        ."expect not value {= total < 0 }";

    public function test_a_walk_with_expressions_reads_and_carries_the_compiled_programs(): void
    {
        $script = (new BwlAnalyzer)->check(self::WALK);
        $this->assertTrue($script->ok(), json_encode($script->toArray()['problems']));
        $steps = $script->toArray()['steps'];

        $this->assertSame('{= total - first }', $steps[2]['args']['value']);
        $this->assertSame('Program', $steps[2]['args']['exprs']['total - first']['type']);
        $this->assertSame(['what' => 'value', 'expression' => '{= total == first + 60.25 }'], array_diff_key($steps[3]['args'], ['exprs' => 1]));
        $this->assertTrue($steps[4]['args']['negated']);
        $this->assertSame('both', $steps[3]['engine'] ?? Bwl::expectations()['value']['engine']);
    }

    public function test_an_expression_is_refused_when_it_reads_an_unsaved_name_does_something_or_is_not_one(): void
    {
        $cases = [
            'type textbox "Amount" = "{= nothing - 1 }"' => '{nothing} is read before anything saved it',
            'save x = "{= y = 1 }"' => 'so it cannot set \"y\"',
            'expect value total > 1' => 'Write the check as one expression in {= }',
            'save x = "{= 1 + "' => 'is not closed',
            "for each row in {rows}\nexpect value {= row.amount > 0 }\nend each" => 'cannot read the loop\'s item row',
        ];
        foreach ($cases as $walk => $says) {
            $script = (new BwlAnalyzer)->check("server fetch rows_of_case as=rows\n".$walk);
            $this->assertFalse($script->ok(), $walk);
            $this->assertStringContainsString($says, json_encode($script->toArray()['problems'], JSON_UNESCAPED_SLASHES), $walk);
        }
    }

    public function test_holds_says_whether_it_is_true_and_a_failure_names_the_expression(): void
    {
        $saved = ['plan.total' => '100.50', 'first.amount' => '40.25', 'guide' => ['not' => 'a value']];
        $this->assertSame(['holds' => true, 'value' => 'true'], Bwl::holds('{= plan.total - first.amount == 60.25 }', $saved));
        $this->assertSame(['holds' => false, 'value' => 'false'], Bwl::holds('{= plan.total < 0 }', $saved));

        $this->expectException(BwlExpressionFailed::class);
        $this->expectExceptionMessage('{= plan.total / 0 } could not be worked out: Cannot divide by zero.');
        Bwl::fill('{= plan.total / 0 }', $saved);
    }

    public function test_the_writer_and_the_judge_are_taught_it(): void
    {
        $spec = BwlSpec::text();
        $this->assertStringContainsString('{= expression }', $spec);
        $this->assertStringContainsString('expect value {= <expression> }', $spec);
        $this->assertStringContainsString('expect value {= ... }', AuditRubric::walk());
    }
}
