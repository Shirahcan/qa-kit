<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * v0.61.0 (Portify plan test-round-tidy-2026-12-16, 05a): a kind of test document says which group it sits in within its
 * audience ("Identity", "Money", "Study"...), so a long list (42 of a client's alone) is offered in groups instead of
 * one continuous grid. Additive: one nullable column, every existing row stays valid; ensureDefaults fills it.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('qa_document_templates') || Schema::hasColumn('qa_document_templates', 'category')) {
            return;
        }
        Schema::table('qa_document_templates', function (Blueprint $t) {
            $t->string('category', 32)->nullable();
        });
    }

    public function down(): void
    {
        // Additive column stays: dropping it would lose an admin's edits.
    }
};
