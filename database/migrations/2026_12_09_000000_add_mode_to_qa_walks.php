<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A walk played as a demo (Portify walkthrough demos, 2026-12-03) is not a test: it never records a verdict and never
 * counts toward coverage. One nullable column: null (every older row) keeps meaning a test run.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('qa_walks', function (Blueprint $t) {
            if (! Schema::hasColumn('qa_walks', 'mode')) {
                $t->string('mode', 16)->nullable();
            }
        });
    }

    public function down(): void
    {
        Schema::table('qa_walks', function (Blueprint $t) {
            if (Schema::hasColumn('qa_walks', 'mode')) {
                $t->dropColumn('mode');
            }
        });
    }
};
