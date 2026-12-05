<?php

namespace Shirahcan\QaKit\Tests;

use Shirahcan\QaKit\Generate\FlagLedger;
use Shirahcan\QaKit\Generate\QaAuditFlag;

/** The judge's flags and their life (v0.32.0, plan porter-resource-memory 18a). */
class FlagLedgerTest extends RegisterTestCase
{
    private const SESSION = '01a2b3c4-0000-7000-8000-0000000000f1';

    public function test_a_fixed_flag_is_replayed_and_a_cannot_fix_flag_is_maintained_with_the_reason(): void
    {
        $ledger = new FlagLedger;
        [$a, $b, $blank] = array_pad($ledger->open(self::SESSION, 'walk:1', [
            ['line' => 20, 'claim' => 'No evidence that Escape closes the dialog.'],
            ['claim' => 'The walk never checks the count clears.'],
            ['line' => 3, 'claim' => '  '],
        ], 12)->all(), 3, null);

        $this->assertNull($blank, 'an empty finding opens no flag');
        $this->assertSame(QaAuditFlag::OPEN, $a->status);
        $this->assertNull($b->line);
        $this->assertFalse($a->fresh()->step_removed);
        $a->update(['step_removed' => true]);
        $this->assertTrue($a->fresh()->view()['step_removed']);
        $a->update(['step_removed' => false]);

        $ledger->answer($a->id, 'fixed', 'Closes with the Close button now.');
        $ledger->answer($b->id, 'cannot_fix', 'The count lives in an aria-label no walk can read.');

        $this->assertSame(QaAuditFlag::MAINTAINED, $b->fresh()->status);
        $this->assertSame('The count lives in an aria-label no walk can read.', $b->fresh()->worker_note);
        $this->assertSame(QaAuditFlag::FIX_CLAIMED, $a->fresh()->status);

        $ledger->settle($a->id, true, 'Line 20 now clicks button "Close", which page #341 shows.', 15);
        $this->assertSame(QaAuditFlag::VERIFIED, $a->fresh()->status);
        $this->assertSame(15, $a->fresh()->closed_audit_seq);
        $this->assertSame([], $ledger->withStatus(self::SESSION, 'walk:1', QaAuditFlag::OPEN)->all());
    }

    public function test_an_unresolved_replay_reopens_the_flag_until_the_ceiling_maintains_it(): void
    {
        $ledger = new FlagLedger;
        $flag = $ledger->open(self::SESSION, 'demo:9', [['line' => 2, 'claim' => 'The caption overstates.']])->first();

        foreach (range(1, FlagLedger::CEILING) as $round) {
            $ledger->answer($flag->id, 'fixed', "Attempt {$round}.");
            $ledger->settle($flag->id, false, "Still overstated ({$round}).");
            $expected = $round < FlagLedger::CEILING ? QaAuditFlag::OPEN : QaAuditFlag::MAINTAINED;
            $this->assertSame($expected, $flag->fresh()->status, "round {$round}");
        }
        $this->assertSame(FlagLedger::CEILING, $flag->fresh()->rounds);
        $this->assertSame('Still overstated (3).', $flag->fresh()->replay_note);
    }

    public function test_a_later_audit_supersedes_a_maintained_flag_and_keeps_its_trail(): void
    {
        $ledger = new FlagLedger;
        $flag = $ledger->open(self::SESSION, 'demo:10', [['claim' => 'The walk does not prove the check: lines 10 and 44.']])->first();
        foreach (range(1, FlagLedger::CEILING) as $round) {
            $ledger->answer($flag->id, 'fixed', "Attempt {$round}.");
            $ledger->settle($flag->id, false, "Still not proven ({$round}).");
        }
        $this->assertSame(QaAuditFlag::MAINTAINED, $flag->fresh()->status);

        $ledger->supersede($flag->id, 'A later audit, on the whole walk: it proves the check.', 7);

        $fresh = $flag->fresh();
        $this->assertSame(QaAuditFlag::VERIFIED, $fresh->status);
        $this->assertSame('A later audit, on the whole walk: it proves the check.', $fresh->replay_note);
        $this->assertSame('Attempt 3.', $fresh->worker_note);
        $this->assertSame(FlagLedger::CEILING, $fresh->rounds);
        $this->assertSame(7, $fresh->closed_audit_seq);

        $open = $ledger->open(self::SESSION, 'demo:10', [['claim' => 'y']])->first();
        $this->assertRefused(fn () => $ledger->supersede($open->id, 'not maintained'));
        $this->assertRefused(fn () => $ledger->supersede($fresh->id, 'already verified'));
    }

    public function test_moves_out_of_order_are_refused(): void
    {
        $ledger = new FlagLedger;
        $flag = $ledger->open(self::SESSION, 'walk:2', [['claim' => 'x']])->first();

        $this->assertRefused(fn () => $ledger->settle($flag->id, true, 'no claim to replay'));
        $this->assertRefused(fn () => $ledger->answer($flag->id, 'fixed', ''));
        $this->assertRefused(fn () => $ledger->answer($flag->id, 'maybe', 'x'));
        $ledger->answer($flag->id, 'cannot_fix', 'Not on any page.');
        $this->assertRefused(fn () => $ledger->answer($flag->id, 'fixed', 'too late'));
    }

    private function assertRefused(callable $move): void
    {
        try {
            $move();
            $this->fail('the move was allowed');
        } catch (\InvalidArgumentException) {
            $this->addToAssertionCount(1);
        }
    }
}
