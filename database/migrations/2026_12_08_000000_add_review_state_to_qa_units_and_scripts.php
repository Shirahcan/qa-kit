<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Generated register rows (v0.15.0, Porter work sessions 2026-12-03): a sub-feature, check or walk Porter generated
 * carries its own review state and the session that made it. Both nullable: NULL means curated (every existing row),
 * so nothing that exists changes meaning.
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['qa_units', 'qa_walk_scripts'] as $table) {
            Schema::table($table, function (Blueprint $t) use ($table) {
                if (! Schema::hasColumn($table, 'review_state')) {
                    $t->string('review_state', 16)->nullable();
                }
                if (! Schema::hasColumn($table, 'work_session_id')) {
                    $t->string('work_session_id', 36)->nullable()->index();
                }
            });
        }
    }

    public function down(): void
    {
        foreach (['qa_units', 'qa_walk_scripts'] as $table) {
            Schema::table($table, function (Blueprint $t) use ($table) {
                foreach (['work_session_id', 'review_state'] as $c) {
                    if (Schema::hasColumn($table, $c)) {
                        if ($c === 'work_session_id') {
                            $t->dropIndex([$c]);
                        }
                        $t->dropColumn($c);
                    }
                }
            });
        }
    }
};
