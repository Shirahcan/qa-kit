<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Audit flags (v0.32.0, owner 2026-12-05, plan porter-resource-memory 18a): every finding the independent judge raises on
 * a generated walk or demo is a record with a life, so a flag is never silently dropped or replaced. The worker answers
 * each one (fixed, or cannot fix and why); the judge replays each claimed fix. New table only.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('qa_audit_flags')) {
            return;
        }
        Schema::create('qa_audit_flags', function (Blueprint $t) {
            $t->id();
            $t->uuid('session_id');
            $t->string('subject', 191);
            $t->unsignedInteger('line')->nullable();
            $t->text('claim');
            $t->string('status', 16)->default('open');
            $t->text('worker_note')->nullable();
            $t->text('replay_note')->nullable();
            $t->unsignedInteger('rounds')->default(0);
            $t->unsignedInteger('opened_audit_seq')->nullable();
            $t->unsignedInteger('closed_audit_seq')->nullable();
            $t->timestamps();
            $t->index(['session_id', 'subject', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('qa_audit_flags');
    }
};
