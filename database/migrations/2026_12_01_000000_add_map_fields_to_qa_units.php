<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The register as a product map (v0.7.0): every node says what it is and who uses it, and an admin's edits survive a
 * re-extract. Additive only: nullable columns, nothing narrowed, renamed or dropped (the create migration has run in
 * production).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('qa_units', function (Blueprint $t) {
            if (! Schema::hasColumn('qa_units', 'description')) {
                $t->text('description')->nullable();
            }
            if (! Schema::hasColumn('qa_units', 'audiences')) {
                $t->json('audiences')->nullable();
            }
            if (! Schema::hasColumn('qa_units', 'edited_fields')) {
                $t->json('edited_fields')->nullable();
            }
            if (! Schema::hasColumn('qa_units', 'edited_by')) {
                $t->string('edited_by', 64)->nullable();
            }
            if (! Schema::hasColumn('qa_units', 'edited_at')) {
                $t->timestamp('edited_at')->nullable();
            }
        });
    }

    public function down(): void
    {
        Schema::table('qa_units', function (Blueprint $t) {
            foreach (['description', 'audiences', 'edited_fields', 'edited_by', 'edited_at'] as $c) {
                if (Schema::hasColumn('qa_units', $c)) {
                    $t->dropColumn($c);
                }
            }
        });
    }
};
