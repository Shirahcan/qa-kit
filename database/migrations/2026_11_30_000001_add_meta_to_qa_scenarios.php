<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * What a scenario says about itself beyond its steps: who it is for, why it matters, which pages and gate it names,
 * where its snapshot lives. Additive and nullable; a scenario without it is still valid.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('qa_scenarios') && ! Schema::hasColumn('qa_scenarios', 'meta')) {
            Schema::table('qa_scenarios', function (Blueprint $table) {
                $table->json('meta')->nullable()->after('priority');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('qa_scenarios', 'meta')) {
            Schema::table('qa_scenarios', fn (Blueprint $table) => $table->dropColumn('meta'));
        }
    }
};
