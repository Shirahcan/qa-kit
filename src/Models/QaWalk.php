<?php

namespace Shirahcan\QaKit\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Shirahcan\QaKit\Bwl\BwlScript;

/**
 * One run of a BWL script for one behaviour check, on the server (`api`) or in the tester's own tab (`tab`).
 * Where it is lives HERE (the cursor), never in the browser: every page load asks for the live walk and resumes at the
 * cursor, which is what survives an impersonation switch and the full reloads the product does.
 *
 * Every change goes through one method below; nothing writes the status or the cursor directly.
 */
class QaWalk extends Model
{
    use HasUuids;

    public const ENGINE_API = 'api';

    public const ENGINE_TAB = 'tab';

    public const QUEUED = 'queued';

    public const RUNNING = 'running';

    public const PAUSED = 'paused';

    /** Every step passed. */
    public const PASSED = 'passed';

    /** Everything the server can check passed; the steps that need the tab were not checked. Not a pass. */
    public const PARTIAL = 'partial';

    public const FAILED = 'failed';

    /** Never ran: a check it builds on failed in the same batch. */
    public const BLOCKED = 'blocked';

    public const STOPPED = 'stopped';

    /**
     * A guided run (2026-12-02, "Run it myself"): its setup steps are done and the TESTER is now testing by hand from
     * the start page. Still live (it holds the tab, its test data and its impersonation) until the tester gives a
     * verdict with {@see finishGuided()}.
     */
    public const GUIDED = 'guided';

    /** The key in `saved` that makes a walk a guided run: what the tester does and checks by hand, and their files. */
    public const GUIDE = '_guided';

    public const LIVE = [self::QUEUED, self::RUNNING, self::PAUSED, self::GUIDED];

    /** A walk played as a demo (2026-12-03): never a verdict, never coverage. Null = a test run. */
    public const MODE_DEMO = 'demo';

    protected $table = 'qa_walks';

    protected $fillable = ['unit_key', 'script_id', 'engine', 'status', 'steps', 'cursor', 'saved', 'started_by', 'acting_as', 'batch_id', 'run_id', 'error', 'started_at', 'ended_at', 'device_id', 'mode'];

    protected $casts = ['steps' => 'array', 'saved' => 'array', 'cursor' => 'integer', 'started_at' => 'datetime', 'ended_at' => 'datetime'];

    /** A new walk over a parsed, analyzed script. A script with errors never becomes a walk. */
    public static function begin(QaUnit $check, BwlScript $script, string $engine, string $startedBy, ?QaWalkScript $source = null, ?string $batchId = null): self
    {
        if (! $script->ok()) {
            throw new \InvalidArgumentException('The walk has problems and cannot run: '.implode(' ', array_map(fn ($p) => "line {$p->line}: {$p->message}", $script->problems)));
        }
        if (! in_array($engine, [self::ENGINE_API, self::ENGINE_TAB], true)) {
            throw new \InvalidArgumentException("A walk runs on the server (api) or in the tab (tab), not {$engine}.");
        }

        return self::create(['unit_key' => $check->key, 'script_id' => $source?->id, 'engine' => $engine, 'status' => self::QUEUED,
            'steps' => $script->toArray()['steps'], 'cursor' => 0, 'saved' => [], 'started_by' => $startedBy, 'batch_id' => $batchId]);
    }

    /** Test runs only: what verdicts and coverage read (a demo run is not a test). */
    public function scopeTests($query)
    {
        return $query->where(fn ($q) => $q->whereNull('mode')->orWhere('mode', '!=', self::MODE_DEMO));
    }

    public function isDemo(): bool
    {
        return $this->mode === self::MODE_DEMO;
    }

    /** The live tab walk this person started, if any: what their tab resumes on every page load. */
    public static function liveInTabFor(string $userId): ?self
    {
        return self::query()->where('started_by', $userId)->where('engine', self::ENGINE_TAB)->whereIn('status', self::LIVE)->latest()->first();
    }

    public function walkSteps(): HasMany
    {
        return $this->hasMany(QaWalkStep::class, 'walk_id')->orderBy('idx');
    }

    /**
     * Whether this browser may take the walk: the browser that started it (any of its tabs, since an impersonation is
     * the whole browser's), or any browser for a walk that never named one (a server walk, an older row). Another of
     * the tester's browsers or devices never picks it up.
     */
    public function belongsToDevice(?string $deviceId): bool
    {
        return $this->device_id === null || ($deviceId !== null && hash_equals((string) $this->device_id, $deviceId));
    }

    public function isLive(): bool
    {
        return in_array($this->status, self::LIVE, true);
    }

    /** @return array<string, mixed>|null the step at the cursor */
    public function currentStep(): ?array
    {
        return ((array) $this->steps)[$this->cursor] ?? null;
    }

    public function start(): void
    {
        $this->mustBe([self::QUEUED, self::PAUSED], 'start');
        $this->forceFill(['status' => self::RUNNING, 'started_at' => $this->started_at ?? now()])->save();
    }

    public function pause(): void
    {
        $this->mustBe([self::RUNNING], 'pause');
        $this->forceFill(['status' => self::PAUSED])->save();
    }

    public function stop(?string $why = null): void
    {
        $this->mustBe(self::LIVE, 'stop');
        $this->forceFill(['status' => self::STOPPED, 'error' => $why, 'ended_at' => now()])->save();
    }

    public function block(string $why): void
    {
        $this->mustBe([self::QUEUED], 'block');
        $this->forceFill(['status' => self::BLOCKED, 'error' => $why, 'ended_at' => now()])->save();
    }

    /** Who the walk acts as from now on (an `as` step), so a reload can say it. */
    public function actAs(?string $person): void
    {
        $this->forceFill(['acting_as' => $person])->save();
    }

    /** Keep a value an earlier step saved, for {name} in later steps. */
    public function remember(string $name, string $value): void
    {
        $this->forceFill(['saved' => array_merge((array) $this->saved, [$name => $value])])->save();
    }

    /**
     * The values a step's {name} can be filled from, as strings. Only plain values: the walk also keeps structured
     * bookkeeping in `saved` (a guided run's guide is an array), which is never a value to fill (2026-12-07: casting
     * every entry to a string turned that guide into "Array to string conversion" and failed every guided setup).
     *
     * @return array<string, string>
     */
    public function fillValues(): array
    {
        $out = [];
        foreach ((array) $this->saved as $k => $v) {
            if (is_scalar($v) || $v === null) {
                $out[(string) $k] = (string) $v;
            }
        }

        return $out;
    }

    /**
     * What the step at $idx did. Only the step at the cursor can be recorded (a stale tab cannot overwrite a later
     * one); recording it moves the cursor on. A failed step ends the walk; the last step finishes it.
     *
     * @param  array<string, mixed>|null  $evidence
     */
    public function record(int $idx, string $status, ?array $evidence = null, ?string $error = null): void
    {
        $this->mustBe([self::RUNNING], 'record a step');
        if ($idx !== $this->cursor) {
            throw new \DomainException("This walk is at step {$this->cursor}, not {$idx}: reload to resume.");
        }
        if (! in_array($status, QaWalkStep::STATUSES, true)) {
            throw new \InvalidArgumentException("A step is passed, failed, not_checked or skipped, not {$status}.");
        }
        $step = $this->currentStep() ?? throw new \DomainException('This walk has no step '.$idx.'.');
        QaWalkStep::query()->updateOrCreate(['walk_id' => $this->id, 'idx' => $idx],
            ['line' => (int) $step['line'], 'verb' => (string) $step['verb'], 'status' => $status, 'evidence' => $evidence, 'error' => $error, 'at' => now()]);

        $this->cursor = $idx + 1;
        if ($status === QaWalkStep::FAILED) {
            $this->forceFill(['status' => self::FAILED, 'error' => $error, 'ended_at' => now()])->save();

            return;
        }
        $this->branch($step, $idx, (array) $evidence);
        $this->save();
        // A hand-walked flow (v0.70.0, owner 2026-12-18): each scene's stage is set up, then the tester takes the scene.
        $guide = ((array) $this->saved)[self::GUIDE] ?? null;
        if (is_array($guide) && $this->cursor < count((array) $this->steps) && in_array($this->cursor, array_map('intval', (array) ($guide['pauses'] ?? [])), true)) {
            $this->forceFill(['status' => self::GUIDED])->save();

            return;
        }
        if ($this->cursor >= count((array) $this->steps)) {
            if (is_array(((array) $this->saved)[self::GUIDE] ?? null)) {
                $this->forceFill(['status' => self::GUIDED])->save();

                return;
            }
            $this->finish();
        }
    }

    /**
     * A conditional (v0.60.0, owner 2026-12-15): an `if` whose check did not hold goes past its `else` (or `end if`);
     * an `else` reached by walking (its `if` held) goes past its `end if`. Every step passed over is logged `skipped`
     * with the reason, so the run shows each line of the walk. ONE place, so every engine branches the same way.
     *
     * @param  array<string, mixed>  $step
     * @param  array<string, mixed>  $evidence
     */
    private function branch(array $step, int $idx, array $evidence): void
    {
        $steps = array_values((array) $this->steps);
        $verb = (string) ($step['verb'] ?? '');
        if ($verb === 'if' && ($evidence['condition'] ?? true) === false) {
            $to = \Shirahcan\QaKit\Bwl\BwlBlocks::whenFalse($steps, $idx);
            $why = "Not taken: the if on line {$step['line']} did not hold.";
        } elseif ($verb === 'else') {
            $to = \Shirahcan\QaKit\Bwl\BwlBlocks::afterElse($steps, $idx);
            $why = "Not taken: the if before line {$step['line']} held, so its else was passed over.";
        } else {
            return;
        }
        for ($i = $idx + 1; $i < $to; $i++) {
            QaWalkStep::query()->updateOrCreate(['walk_id' => $this->id, 'idx' => $i],
                ['line' => (int) ($steps[$i]['line'] ?? 0), 'verb' => (string) ($steps[$i]['verb'] ?? ''), 'status' => QaWalkStep::SKIPPED,
                    'evidence' => ['why' => $why], 'error' => null, 'at' => now()]);
        }
        $this->cursor = $to;
    }

    /**
     * A hand-walked flow's "Next scene" (v0.70.0, owner 2026-12-18): a run waiting on a scene takes the next scene's
     * stage from where it stopped. Never past the last step: the last scene ends with the verdict.
     */
    public function resumeGuided(): void
    {
        $this->mustBe([self::GUIDED], 'go on to the next scene');
        if ($this->cursor >= count((array) $this->steps)) {
            throw new \DomainException('This was the last scene: give the verdict instead.');
        }
        $this->forceFill(['status' => self::RUNNING])->save();
    }

    /**
     * Whether a guided run waits part way (a scene of a hand-walked flow) rather than at its end, so the tester's next
     * move is "Next scene" and not only the verdict.
     */
    public function waitsMidway(): bool
    {
        return $this->status === self::GUIDED && $this->cursor < count((array) $this->steps);
    }

    /**
     * The tester's own verdict on a guided run: passed, failed or blocked (the product would not let them test it),
     * or stopped (abandoned, no verdict). A run waiting part way (a scene of a flow) may end here too: stopped, or
     * a verdict on the whole story.
     */
    public function finishGuided(string $status, ?string $why = null): void
    {
        $this->mustBe([self::GUIDED], 'take a verdict');
        if (! in_array($status, [self::PASSED, self::FAILED, self::BLOCKED, self::STOPPED], true)) {
            throw new \InvalidArgumentException("A guided run ends passed, failed, blocked or stopped, not {$status}.");
        }
        $this->forceFill(['status' => $status, 'error' => $why, 'ended_at' => now()])->save();
    }

    private function finish(): void
    {
        $unchecked = $this->walkSteps()->where('status', QaWalkStep::NOT_CHECKED)->exists();
        $this->forceFill(['status' => $unchecked ? self::PARTIAL : self::PASSED, 'ended_at' => now()])->save();
    }

    /** @param  list<string>  $from */
    private function mustBe(array $from, string $what): void
    {
        if (! in_array($this->status, $from, true)) {
            throw new \DomainException("A {$this->status} walk cannot {$what}.");
        }
    }
}
