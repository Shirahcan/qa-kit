<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * v0.36.0 (Portify plan walk-named-fetchers 01, owner 2026-12-06): a walk's raw reads and writes become NAMED fetchers,
 * crafted on the server from Porter's intent, private to ONE script and gone with it. The spec (model, conditions) is
 * server-only and never leaves in a response; walk text carries the name alone.
 *
 * Additive only: one new table. The cascade is the "dropped with the walk" rule, so no clean-up job can forget it.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('qa_walk_fetchers')) {
            return;
        }

        Schema::create('qa_walk_fetchers', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignUuid('script_id')->constrained('qa_walk_scripts')->cascadeOnDelete();
            $t->string('name', 64);
            $t->string('kind', 16); // fetch | make
            $t->string('purpose', 255);
            $t->json('spec');
            $t->json('params')->nullable();
            $t->json('proof')->nullable();
            $t->string('source', 16)->default('porter'); // porter | authored
            $t->timestamps();
            $t->unique(['script_id', 'name']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('qa_walk_fetchers');
    }
};
