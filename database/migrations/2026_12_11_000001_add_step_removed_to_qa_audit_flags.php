<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * v0.32.2 (Portify 2026-12-05): a fix that DELETED the flagged step is recorded as such, keeping the flag's original
 * line, so the replay settles it instead of judging it against an unrelated whole-walk verdict. Additive column only.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('qa_audit_flags') && ! Schema::hasColumn('qa_audit_flags', 'step_removed')) {
            Schema::table('qa_audit_flags', function (Blueprint $t) {
                $t->boolean('step_removed')->default(false)->after('line');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('qa_audit_flags', 'step_removed')) {
            Schema::table('qa_audit_flags', fn (Blueprint $t) => $t->dropColumn('step_removed'));
        }
    }
};
