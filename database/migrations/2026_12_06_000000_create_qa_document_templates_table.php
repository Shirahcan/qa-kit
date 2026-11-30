<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Test document templates (roadmap Part C, v0.10.0): the DATA layout of each kind of document a tester can generate
 * (passport, bank statement...), editable by an admin without a deploy. A new table; nothing existing changes.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('qa_document_templates')) {
            return;
        }
        Schema::create('qa_document_templates', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->string('kind', 64)->unique();
            $t->string('title');
            $t->text('description')->nullable();
            // [{name, label, source, default}]: source is person.<fact>, date:<relative>, generated:<shape> or literal.
            $t->json('fields');
            // What the reader must find on it: a passport's machine-readable zone, a photo.
            $t->boolean('has_mrz')->default(false);
            $t->boolean('has_photo')->default(false);
            $t->boolean('active')->default(true);
            $t->string('updated_by')->nullable();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('qa_document_templates');
    }
};
