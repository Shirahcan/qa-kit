<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The test register (spec: Portify docs/superpowers/specs/2026-11-29-porter-test-register-design.md, section 3).
 * Every table is NEW, so the migration is ship-dark safe: nothing a live path reads is touched. Each create is
 * guarded, so a re-run is a no-op.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('qa_units')) {
            Schema::create('qa_units', function (Blueprint $t) {
                $t->uuid('id')->primary();
                $t->string('key', 512)->unique();
                $t->string('parent_key', 512)->nullable()->index();
                $t->string('level', 10); // suite, feature, unit, atomic
                $t->string('kind', 40);
                $t->string('source', 60)->index();
                $t->string('title', 300);
                $t->json('detail')->nullable();
                $t->string('fingerprint', 64);
                $t->string('suite_key', 191)->nullable()->index();
                $t->string('feature_key', 191)->nullable()->index();
                $t->string('excluded_reason', 500)->nullable();
                $t->timestamp('retired_at')->nullable();
                $t->timestamps();
            });
        }

        if (! Schema::hasTable('qa_scenarios')) {
            Schema::create('qa_scenarios', function (Blueprint $t) {
                $t->uuid('id')->primary();
                $t->string('key', 120)->unique();
                $t->string('title', 300);
                $t->string('status', 12)->default('draft'); // draft, approved, retired
                $t->string('origin', 12); // imported, porter, human
                $t->string('priority', 2)->default('P2');
                $t->uuid('current_version_id')->nullable();
                $t->boolean('needs_review')->default(false);
                $t->boolean('drafting_pending')->default(false);
                $t->string('drafting_error', 1000)->nullable();
                $t->timestamps();
            });
        }

        if (! Schema::hasTable('qa_scenario_versions')) {
            Schema::create('qa_scenario_versions', function (Blueprint $t) {
                $t->uuid('id')->primary();
                $t->foreignUuid('scenario_id')->constrained('qa_scenarios')->cascadeOnDelete();
                $t->unsignedInteger('version');
                $t->json('steps');
                $t->json('checks');
                $t->string('author_user_id', 64)->nullable();
                $t->string('change_note', 500)->nullable();
                $t->timestamp('created_at')->nullable();
                $t->unique(['scenario_id', 'version']);
            });
        }

        if (! Schema::hasTable('qa_scenario_units')) {
            Schema::create('qa_scenario_units', function (Blueprint $t) {
                $t->foreignUuid('scenario_version_id')->constrained('qa_scenario_versions')->cascadeOnDelete();
                $t->string('unit_key', 512);
                $t->primary(['scenario_version_id', 'unit_key']);
                $t->index('unit_key');
            });
        }

        if (! Schema::hasTable('qa_claims')) {
            Schema::create('qa_claims', function (Blueprint $t) {
                $t->uuid('id')->primary();
                $t->string('unit_key', 512)->index();
                $t->string('tester_user_id', 64)->index();
                // dev (developer testing) or ux (UI/UX testing by the non-technical group): a claim holds work in ONE phase
                $t->string('phase', 8)->default('dev')->index();
                $t->timestamp('claimed_at');
                $t->timestamp('expires_at');
                $t->timestamp('released_at')->nullable();
                $t->timestamps();
            });
        }

        if (! Schema::hasTable('qa_runs')) {
            Schema::create('qa_runs', function (Blueprint $t) {
                $t->uuid('id')->primary();
                $t->foreignUuid('scenario_version_id')->constrained('qa_scenario_versions')->cascadeOnDelete();
                $t->string('tester_user_id', 64)->index();
                $t->string('runner', 20)->default('human'); // human, porter_browser
                $t->string('phase', 8)->default('dev')->index(); // dev or ux: the tester's group at the start
                $t->json('setup')->nullable();
                $t->string('commit', 40)->nullable();
                $t->timestamp('started_at');
                $t->timestamp('finished_at')->nullable();
                $t->string('verdict', 10)->nullable(); // passed, failed, abandoned
                $t->text('notes')->nullable();
                $t->string('finding_id', 64)->nullable();
                $t->timestamps();
            });
        }

        if (! Schema::hasTable('qa_run_evidence')) {
            Schema::create('qa_run_evidence', function (Blueprint $t) {
                $t->uuid('id')->primary();
                $t->foreignUuid('run_id')->constrained('qa_runs')->cascadeOnDelete();
                $t->string('kind', 12); // request, page_state, email, error, document
                $t->string('unit_key', 512)->nullable()->index();
                $t->string('source_id', 191)->nullable(); // the row it came from, so collecting twice adds nothing
                $t->json('payload')->nullable();
                $t->timestamp('created_at')->nullable();
                $t->index(['run_id', 'kind', 'source_id']);
            });
        }

        if (! Schema::hasTable('qa_coverage')) {
            // One row per atomic unit AND phase: a check passed by the developers is not yet passed in UI/UX testing.
            Schema::create('qa_coverage', function (Blueprint $t) {
                $t->uuid('id')->primary();
                $t->string('unit_key', 512);
                $t->string('phase', 8)->default('dev');
                $t->unique(['unit_key', 'phase']);
                $t->uuid('last_passed_run_id')->nullable();
                $t->string('commit', 40)->nullable();
                $t->boolean('stale')->default(false);
                $t->timestamps();
            });
        }

        // Who tests, and in which group (one group each): developers test first, non-technical testers try what the
        // developers passed. Added by an admin from the platform's admins.
        if (! Schema::hasTable('qa_testers')) {
            Schema::create('qa_testers', function (Blueprint $t) {
                $t->uuid('id')->primary();
                $t->string('user_id', 64)->unique();
                $t->string('group', 20); // developer, non_technical
                $t->string('added_by', 64)->nullable();
                $t->timestamps();
            });
        }

        if (! Schema::hasTable('qa_area_rules')) {
            Schema::create('qa_area_rules', function (Blueprint $t) {
                $t->uuid('id')->primary();
                $t->string('match_type', 20); // route_prefix, page_prefix, source
                $t->string('pattern', 300);
                $t->string('suite_key', 191);
                $t->string('suite_title', 200);
                $t->string('feature_key', 191);
                $t->string('feature_title', 200);
                $t->unsignedInteger('position')->default(100);
                $t->timestamps();
            });
        }
    }

    public function down(): void
    {
        foreach (['qa_area_rules', 'qa_testers', 'qa_coverage', 'qa_run_evidence', 'qa_runs', 'qa_claims', 'qa_scenario_units', 'qa_scenario_versions', 'qa_scenarios', 'qa_units'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
