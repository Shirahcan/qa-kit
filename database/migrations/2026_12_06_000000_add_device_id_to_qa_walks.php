<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A tab walk belongs to the browser (device) that started it, every tab of it, since an impersonation is the whole browser's (v0.10.1, Portify owner 2026-12-01: "Porter runs/walks should
 * be scoped to the initiating device ... so a device isn't hijacked"). One nullable column: a walk without it (older
 * rows, server walks) keeps behaving as before.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('qa_walks', function (Blueprint $t) {
            if (! Schema::hasColumn('qa_walks', 'device_id')) {
                $t->string('device_id', 64)->nullable();
            }
        });
    }

    public function down(): void
    {
        Schema::table('qa_walks', function (Blueprint $t) {
            if (Schema::hasColumn('qa_walks', 'device_id')) {
                $t->dropColumn('device_id');
            }
        });
    }
};
