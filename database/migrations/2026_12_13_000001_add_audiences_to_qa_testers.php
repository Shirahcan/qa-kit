<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * v0.55.1 (Portify plan flow-tester-passes): which audiences' flows a tester takes. Nullable: every existing tester
 * keeps taking every audience until they choose.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('qa_testers') || Schema::hasColumn('qa_testers', 'audiences')) {
            return;
        }
        Schema::table('qa_testers', function (Blueprint $t) {
            $t->json('audiences')->nullable();
        });
    }

    public function down(): void
    {
        // Additive: kept, so a tester's choice is never lost.
    }
};
