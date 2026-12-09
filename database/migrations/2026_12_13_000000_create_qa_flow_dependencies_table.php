<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * v0.55.0 (Portify plan flow-tester-passes): which unit checks each scene of a flow re-proves. A flow opens to testers
 * when every check it lists has a current pass. A new table; nothing existing changes.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('qa_flow_dependencies')) {
            return;
        }
        Schema::create('qa_flow_dependencies', function (Blueprint $t) {
            $t->id();
            $t->string('flow_key', 191);
            $t->string('scene_id', 80);
            $t->string('unit_key', 191);
            $t->unsignedSmallInteger('position')->default(0);
            $t->timestamps();
            $t->unique(['flow_key', 'scene_id', 'unit_key'], 'qa_flow_dep_unique');
            $t->index('unit_key');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('qa_flow_dependencies');
    }
};
