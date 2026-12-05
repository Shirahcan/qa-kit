<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Resources (v0.29.0, owner 2026-12-05, plan porter-resource-memory 1a): every page capture and code file a work
 * session reads, stored verbatim and numbered (`page #n`, `source #n`), never part of the assistant's memory; and every
 * chunk of one served to a reader, so "read in full" is a fact the host owns. New tables only.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('qa_resources')) {
            Schema::create('qa_resources', function (Blueprint $t) {
                $t->id();
                $t->string('kind', 16);
                $t->string('locator', 1024);
                $t->string('pattern', 512)->index();
                $t->string('audience', 32)->nullable();
                $t->string('person', 191)->nullable();
                $t->string('state_fingerprint', 191)->nullable();
                $t->char('content_hash', 64);
                $t->char('identity_hash', 64)->unique();
                $t->longText('body');
                $t->json('toc')->nullable();
                $t->unsignedInteger('tokens')->default(0);
                $t->uuid('session_id')->nullable()->index();
                $t->timestamps();
            });
        }
        if (! Schema::hasTable('qa_resource_reads')) {
            Schema::create('qa_resource_reads', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('resource_id');
                $t->uuid('session_id');
                $t->string('reader', 16);
                $t->unsignedInteger('chunk');
                $t->unsignedInteger('of');
                $t->unsignedInteger('chunk_tokens');
                $t->timestamp('created_at')->nullable();
                $t->index(['session_id', 'resource_id', 'reader']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('qa_resource_reads');
        Schema::dropIfExists('qa_resources');
    }
};
