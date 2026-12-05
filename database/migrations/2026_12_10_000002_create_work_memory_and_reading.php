<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Working memory and reading (v0.30.0, plan porter-resource-memory 8a): every version of a reader's working memory in a
 * session (one row per turn that changed it, so the work card can show how it grew), and the queue of resources a
 * reader must read in full, chunk by chunk. New tables only.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('qa_work_memories')) {
            Schema::create('qa_work_memories', function (Blueprint $t) {
                $t->id();
                $t->uuid('session_id');
                $t->string('reader', 32);
                $t->unsignedInteger('version');
                $t->json('memory');
                $t->json('refused')->nullable();
                $t->timestamp('created_at')->nullable();
                $t->unique(['session_id', 'reader', 'version']);
            });
        }
        if (! Schema::hasTable('qa_reading_queue')) {
            Schema::create('qa_reading_queue', function (Blueprint $t) {
                $t->id();
                $t->uuid('session_id');
                $t->string('reader', 32);
                $t->unsignedBigInteger('resource_id');
                $t->unsignedInteger('chunk_tokens');
                $t->unsignedInteger('next_chunk')->default(1);
                $t->unsignedInteger('of')->nullable();
                $t->string('about', 255)->nullable();
                $t->timestamp('done_at')->nullable();
                $t->timestamps();
                $t->index(['session_id', 'reader', 'done_at']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('qa_reading_queue');
        Schema::dropIfExists('qa_work_memories');
    }
};
