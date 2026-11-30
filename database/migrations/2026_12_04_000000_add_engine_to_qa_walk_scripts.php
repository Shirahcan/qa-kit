<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** A script per engine (v0.9.1): a tab walk clicks, a server walk calls the same routes. One nullable column. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('qa_walk_scripts', function (Blueprint $t) {
            if (! Schema::hasColumn('qa_walk_scripts', 'engine')) {
                $t->string('engine', 8)->nullable();
            }
        });
    }

    public function down(): void
    {
        Schema::table('qa_walk_scripts', function (Blueprint $t) {
            if (Schema::hasColumn('qa_walk_scripts', 'engine')) {
                $t->dropColumn('engine');
            }
        });
    }
};
