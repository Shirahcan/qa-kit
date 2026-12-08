<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * v0.53.0 (Portify plan walk-made-files-2026-12-08, T0): a template can be a LETTER (a body with {field} placeholders),
 * says which slot titles mean it (aliases), whose document it is (audience) and who issues it. Additive only: four
 * nullable columns, every existing row stays valid and reads as before.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('qa_document_templates') || Schema::hasColumn('qa_document_templates', 'aliases')) {
            return;
        }
        Schema::table('qa_document_templates', function (Blueprint $t) {
            $t->text('body')->nullable();
            $t->json('aliases')->nullable();
            $t->string('audience', 32)->nullable();
            $t->string('issuer', 160)->nullable();
        });
    }

    public function down(): void
    {
        // Additive columns stay: dropping them would lose an admin's edits.
    }
};
