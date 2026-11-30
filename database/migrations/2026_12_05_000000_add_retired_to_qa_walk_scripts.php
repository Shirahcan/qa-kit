<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A script can be retired (v0.9.2): a walk that went wrong because of the script itself (a step the walk tooling
 * refused) is never replayed, and the next write is told what went wrong. Two nullable columns, nothing else changes.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('qa_walk_scripts', function (Blueprint $t) {
            if (! Schema::hasColumn('qa_walk_scripts', 'retired_at')) {
                $t->timestamp('retired_at')->nullable();
            }
            if (! Schema::hasColumn('qa_walk_scripts', 'retired_because')) {
                $t->text('retired_because')->nullable();
            }
        });
    }

    public function down(): void
    {
        Schema::table('qa_walk_scripts', function (Blueprint $t) {
            foreach (['retired_at', 'retired_because'] as $c) {
                if (Schema::hasColumn('qa_walk_scripts', $c)) {
                    $t->dropColumn($c);
                }
            }
        });
    }
};
