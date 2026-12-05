<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Work sessions and their logs (v0.29.0, owner 2026-12-05: shared from Portify, where they began on 2026-12-03). The
 * table names come from config (`qa-kit.work`), so a product that already has them (Portify: porter_work_*) keeps them:
 * every create and column here runs only when missing. New tables and columns only.
 */
return new class extends Migration
{
    public function up(): void
    {
        $sessions = (string) config('qa-kit.work.sessions_table', 'qa_work_sessions');
        $steps = (string) config('qa-kit.work.steps_table', 'qa_work_steps');
        if (! Schema::hasTable($sessions)) {
            Schema::create($sessions, function (Blueprint $t) {
                $t->uuid('id')->primary();
                $t->string('kind', 32);
                $t->string('title')->nullable();
                $t->text('goal');
                $t->json('scope')->nullable();
                $t->string('owner_user_id', 36)->index();
                $t->string('status', 24)->index();
                $t->json('waiting')->nullable();
                $t->unsignedInteger('allowance_calls')->nullable();
                $t->unsignedInteger('allowance_tokens')->nullable();
                $t->unsignedInteger('spent_calls')->default(0);
                $t->unsignedBigInteger('spent_tokens')->default(0);
                $t->timestamp('paused_at')->nullable();
                $t->timestamps();
            });
        }
        if (! Schema::hasTable($steps)) {
            Schema::create($steps, function (Blueprint $t) {
                $t->id();
                $t->uuid('session_id')->index();
                $t->unsignedInteger('seq');
                $t->string('type', 16);
                $t->string('tool', 64)->nullable();
                $t->text('summary');
                $t->json('data')->nullable();
                $t->timestamp('created_at')->nullable();
                $t->unique(['session_id', 'seq']);
            });
        }
    }

    public function down(): void
    {
        // Never dropped by the kit: a product's existing tables share these names.
    }
};
