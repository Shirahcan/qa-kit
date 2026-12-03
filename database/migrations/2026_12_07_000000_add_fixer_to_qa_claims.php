<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A developer's claim names the developer who fixes what it finds (v0.14.0, Portify owner 2026-12-03: "they select which
 * one of the dev testers is responsible for fixes so issues and errors notifications are sent to them on completion").
 * One nullable column: a claim without it (older rows, UI/UX and overseer claims) means the claimer fixes it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('qa_claims', function (Blueprint $t) {
            if (! Schema::hasColumn('qa_claims', 'fixer_user_id')) {
                $t->string('fixer_user_id', 64)->nullable();
            }
        });
    }

    public function down(): void
    {
        Schema::table('qa_claims', function (Blueprint $t) {
            if (Schema::hasColumn('qa_claims', 'fixer_user_id')) {
                $t->dropColumn('fixer_user_id');
            }
        });
    }
};
