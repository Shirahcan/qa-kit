<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * v0.40.0 (Portify plan walk-raw-queries-out, owner 2026-12-06 "A"): a named fetcher can belong to something that is not
 * a walk script, named by an OWNER KEY the product chooses (Portify: "demo:<id>", the same key a demo's run carries as
 * its unit_key). A demo has no script, so before this it could hold no fetcher and had to keep its raw reads.
 *
 * Additive and compatible: a new nullable column with its own unique (owner_key, name), and script_id widened from NOT
 * NULL to NULL. Every existing row has a script_id and keeps it; nothing is narrowed, renamed or dropped.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('qa_walk_fetchers') || Schema::hasColumn('qa_walk_fetchers', 'owner_key')) {
            return;
        }
        Schema::table('qa_walk_fetchers', function (Blueprint $t) {
            $t->uuid('script_id')->nullable()->change();
            $t->string('owner_key', 100)->nullable()->after('script_id');
            $t->unique(['owner_key', 'name']);
        });
    }

    public function down(): void
    {
        if (Schema::hasColumn('qa_walk_fetchers', 'owner_key')) {
            Schema::table('qa_walk_fetchers', function (Blueprint $t) {
                $t->dropUnique(['owner_key', 'name']);
                $t->dropColumn('owner_key');
            });
        }
    }
};
