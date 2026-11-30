<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Behaviour checks (v0.8.0): a check that says what a feature must DO carries its spec (where it starts, where it
 * happens, what is done, what to expect) and the checks it builds on. Additive only: two nullable JSON columns,
 * nothing narrowed, renamed or dropped (the register's tables have run in production).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('qa_units', function (Blueprint $t) {
            if (! Schema::hasColumn('qa_units', 'spec')) {
                $t->json('spec')->nullable();
            }
            if (! Schema::hasColumn('qa_units', 'builds_on')) {
                $t->json('builds_on')->nullable();
            }
        });
    }

    public function down(): void
    {
        Schema::table('qa_units', function (Blueprint $t) {
            foreach (['spec', 'builds_on'] as $c) {
                if (Schema::hasColumn('qa_units', $c)) {
                    $t->dropColumn($c);
                }
            }
        });
    }
};
