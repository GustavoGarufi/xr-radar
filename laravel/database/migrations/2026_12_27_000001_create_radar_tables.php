<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->boolean('is_admin')->default(false);
        });

        Schema::create('categories', function (Blueprint $table) {
            $table->id();
            $table->string('slug')->unique();
            $table->string('name');
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('topics', function (Blueprint $table) {
            $table->id();
            $table->string('slug')->unique();
            $table->boolean('enabled')->default(true);
            $table->timestamps();
        });

        Schema::create('category_topic', function (Blueprint $table) {
            $table->foreignId('category_id')->constrained()->cascadeOnDelete();
            $table->foreignId('topic_id')->constrained()->cascadeOnDelete();
            $table->primary(['category_id', 'topic_id']);
        });

        Schema::create('discovery_settings', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('revision')->unique();
            $table->json('payload');
            $table->boolean('active')->default(true);
            $table->timestamps();
        });

        Schema::create('projects', function (Blueprint $table) {
            $table->id();
            $table->string('provider', 32)->default('github');
            $table->string('external_id', 32);
            $table->string('owner');
            $table->string('name');
            $table->string('full_name');
            $table->string('html_url');
            $table->text('description')->nullable();
            $table->string('language')->nullable();
            $table->string('license_spdx')->nullable();
            $table->string('license_status', 32)->default('missing');
            $table->unsignedInteger('stars')->nullable();
            $table->unsignedInteger('forks')->nullable();
            $table->unsignedInteger('open_issues')->nullable();
            $table->timestamp('github_created_at')->nullable();
            $table->timestamp('pushed_at')->nullable();
            $table->timestamp('github_updated_at')->nullable();
            $table->boolean('archived')->default(false);
            $table->boolean('fork')->default(false);
            $table->string('visibility', 16)->default('public');
            $table->string('default_branch')->nullable();
            $table->timestamp('first_seen_at');
            $table->timestamp('last_observed_at')->nullable();
            $table->timestamp('last_successful_refresh_at')->nullable();
            $table->timestamp('last_refresh_attempt_at')->nullable();
            $table->timestamp('last_release_check_at')->nullable();
            $table->timestamp('last_release_success_at')->nullable();
            $table->boolean('needs_review')->default(false);
            $table->string('review_reason')->nullable();
            $table->timestamp('hidden_at')->nullable();
            $table->string('hidden_reason')->nullable();
            $table->timestamp('source_observed_at')->nullable();
            $table->timestamps();
            $table->unique(['provider', 'external_id']);
            $table->index(['visibility', 'hidden_at', 'license_status']);
        });

        Schema::create('project_topic', function (Blueprint $table) {
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->foreignId('topic_id')->constrained()->cascadeOnDelete();
            $table->primary(['project_id', 'topic_id']);
        });

        Schema::create('observations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->date('observed_on');
            $table->timestamp('acquired_at');
            $table->unsignedInteger('stars')->nullable();
            $table->unsignedInteger('forks')->nullable();
            $table->timestamp('pushed_at')->nullable();
            $table->uuid('run_id')->nullable();
            $table->timestamps();
            $table->unique(['project_id', 'observed_on']);
        });

        Schema::create('releases', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->string('external_release_id', 32);
            $table->string('tag_name');
            $table->string('name')->nullable();
            $table->string('html_url');
            $table->boolean('prerelease')->default(false);
            $table->timestamp('published_at')->nullable();
            $table->timestamp('github_created_at')->nullable();
            $table->timestamps();
            $table->unique(['project_id', 'external_release_id']);
        });

        Schema::create('collection_runs', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('job', 32);
            $table->string('trigger', 16);
            $table->string('occurrence_key')->unique();
            $table->unsignedInteger('settings_revision')->nullable();
            $table->timestamp('as_of');
            $table->string('status', 24)->default('pending');
            $table->unsignedInteger('units_total')->default(0);
            $table->unsignedInteger('units_succeeded')->default(0);
            $table->unsignedInteger('units_failed')->default(0);
            $table->unsignedInteger('projects_discovered')->default(0);
            $table->unsignedInteger('projects_updated')->default(0);
            $table->unsignedInteger('rejected_rows')->default(0);
            $table->unsignedInteger('request_budget_used')->default(0);
            $table->boolean('capped')->default(false);
            $table->boolean('partial_coverage')->default(false);
            $table->string('stop_reason')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();
        });

        Schema::create('collection_units', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('run_id');
            $table->string('operation', 32);
            $table->string('target');
            $table->json('payload');
            $table->string('status', 24)->default('pending');
            $table->unsignedInteger('attempts')->default(0);
            $table->uuid('attempt_token')->nullable();
            $table->timestamp('lease_expires_at')->nullable();
            $table->timestamp('available_at')->nullable();
            $table->unsignedInteger('rejected_count')->default(0);
            $table->boolean('incomplete_results')->default(false);
            $table->boolean('capped')->default(false);
            $table->string('error_code')->nullable();
            $table->string('error_message')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();
            $table->unique(['run_id', 'operation', 'target']);
            $table->foreign('run_id')->references('id')->on('collection_runs')->cascadeOnDelete();
        });

        Schema::create('discovery_evidence', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->uuid('run_id');
            $table->string('topic');
            $table->string('mode', 16);
            $table->timestamps();
            $table->unique(['project_id', 'run_id', 'topic', 'mode']);
        });

        Schema::create('source_snapshots', function (Blueprint $table) {
            $table->id();
            $table->string('source', 32)->unique();
            $table->string('title')->nullable();
            $table->date('published_on')->nullable();
            $table->string('source_url');
            $table->string('publisher')->nullable();
            $table->timestamp('acquired_at')->nullable();
            $table->timestamp('last_attempt_at')->nullable();
            $table->string('last_error_code')->nullable();
            $table->string('last_error_message')->nullable();
            $table->timestamps();
        });

        Schema::create('quota_cooldowns', function (Blueprint $table) {
            $table->id();
            $table->string('resource', 32)->unique();
            $table->timestamp('cool_until');
            $table->string('reason')->nullable();
            $table->timestamps();
        });

        Schema::create('audit_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('action');
            $table->string('target_type')->nullable();
            $table->string('target_id')->nullable();
            $table->json('before')->nullable();
            $table->json('after')->nullable();
            $table->string('reason')->nullable();
            $table->uuid('correlation_id')->nullable();
            $table->timestamp('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('audit_events');
        Schema::dropIfExists('quota_cooldowns');
        Schema::dropIfExists('source_snapshots');
        Schema::dropIfExists('discovery_evidence');
        Schema::dropIfExists('collection_units');
        Schema::dropIfExists('collection_runs');
        Schema::dropIfExists('releases');
        Schema::dropIfExists('observations');
        Schema::dropIfExists('project_topic');
        Schema::dropIfExists('projects');
        Schema::dropIfExists('discovery_settings');
        Schema::dropIfExists('category_topic');
        Schema::dropIfExists('topics');
        Schema::dropIfExists('categories');
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('is_admin');
        });
    }
};
