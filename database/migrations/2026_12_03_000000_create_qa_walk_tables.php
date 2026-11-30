<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Walks (v0.9.0): Porter runs a behaviour check, on the server or in the tester's own browser tab, from a BWL script.
 * - qa_walk_scripts: the script for one check's spec (its fingerprint): written once, replayed with no AI.
 * - qa_walks: one run of a script: where it is (cursor), its state, who started it, who it is acting as.
 * - qa_walk_steps: what each step did, with its evidence.
 * Additive only: three new tables.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('qa_walk_scripts')) {
            Schema::create('qa_walk_scripts', function (Blueprint $t) {
                $t->uuid('id')->primary();
                $t->string('unit_key', 191)->index();
                $t->string('fingerprint', 64);
                $t->longText('script');
                $t->string('source', 16)->default('porter'); // porter | person
                $t->boolean('needs_review')->default(false);
                $t->string('written_by', 64)->nullable();
                $t->timestamps();
                $t->index(['unit_key', 'fingerprint']);
            });
        }
        if (! Schema::hasTable('qa_walks')) {
            Schema::create('qa_walks', function (Blueprint $t) {
                $t->uuid('id')->primary();
                $t->string('unit_key', 191)->index();
                $t->uuid('script_id')->nullable()->index();
                $t->string('engine', 8); // api | tab
                $t->string('status', 16)->default('queued')->index();
                $t->json('steps')->nullable();
                $t->unsignedInteger('cursor')->default(0);
                $t->json('saved')->nullable(); // {name} values the walk saved
                $t->string('started_by', 64)->index();
                $t->string('acting_as', 191)->nullable();
                $t->uuid('batch_id')->nullable()->index();
                $t->uuid('run_id')->nullable();
                $t->text('error')->nullable();
                $t->timestamp('started_at')->nullable();
                $t->timestamp('ended_at')->nullable();
                $t->timestamps();
            });
        }
        if (! Schema::hasTable('qa_walk_steps')) {
            Schema::create('qa_walk_steps', function (Blueprint $t) {
                $t->id();
                $t->uuid('walk_id')->index();
                $t->unsignedInteger('idx');
                $t->unsignedInteger('line');
                $t->string('verb', 16);
                $t->string('status', 16); // passed | failed | not_checked | skipped
                $t->json('evidence')->nullable();
                $t->text('error')->nullable();
                $t->timestamp('at')->nullable();
                $t->unique(['walk_id', 'idx']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('qa_walk_steps');
        Schema::dropIfExists('qa_walks');
        Schema::dropIfExists('qa_walk_scripts');
    }
};
