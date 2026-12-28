<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('projects', function (Blueprint $table) {
            $table->timestamp('last_issue_history_check_at')->nullable();
            $table->timestamp('last_issue_history_success_at')->nullable();
            $table->timestamp('last_pull_check_at')->nullable();
            $table->timestamp('last_pull_success_at')->nullable();
            $table->timestamp('last_community_check_at')->nullable();
            $table->timestamp('last_community_success_at')->nullable();
        });

        Schema::create('issues', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->string('external_id', 32);
            $table->unsignedInteger('number');
            $table->string('title', 300);
            $table->string('state', 16);
            $table->string('html_url');
            $table->json('labels');
            $table->boolean('opportunity')->default(false);
            $table->foreignId('reporter_account_id')->nullable()->constrained('github_accounts')->nullOnDelete();
            $table->foreignId('closer_account_id')->nullable()->constrained('github_accounts')->nullOnDelete();
            $table->timestamp('github_created_at');
            $table->timestamp('github_updated_at');
            $table->timestamp('closed_at')->nullable();
            $table->timestamp('acquired_at');
            $table->timestamps();
            $table->unique(['project_id', 'external_id']);
            $table->unique(['project_id', 'number']);
            $table->index(['project_id', 'state']);
            $table->index(['opportunity', 'state']);
        });

        Schema::create('pull_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->string('external_id', 32);
            $table->unsignedInteger('number');
            $table->string('title', 300);
            $table->string('state', 16);
            $table->boolean('draft')->default(false);
            $table->string('html_url');
            $table->foreignId('author_account_id')->nullable()->constrained('github_accounts')->nullOnDelete();
            $table->foreignId('merger_account_id')->nullable()->constrained('github_accounts')->nullOnDelete();
            $table->timestamp('github_created_at');
            $table->timestamp('github_updated_at');
            $table->timestamp('closed_at')->nullable();
            $table->timestamp('merged_at')->nullable();
            $table->boolean('reviews_sampled')->default(false);
            $table->timestamp('acquired_at');
            $table->timestamps();
            $table->unique(['project_id', 'external_id']);
            $table->unique(['project_id', 'number']);
            $table->index(['project_id', 'state']);
        });

        Schema::create('pull_request_reviews', function (Blueprint $table) {
            $table->id();
            $table->foreignId('pull_request_id')->constrained('pull_requests')->cascadeOnDelete();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->string('external_id', 32);
            $table->string('state', 40);
            $table->string('html_url')->nullable();
            $table->foreignId('reviewer_account_id')->nullable()->constrained('github_accounts')->nullOnDelete();
            $table->timestamp('submitted_at')->nullable();
            $table->timestamp('acquired_at');
            $table->timestamps();
            $table->unique('external_id');
        });

        Schema::create('issue_sync_cursors', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->timestamp('issue_since')->nullable();
            $table->unsignedInteger('issue_next_page')->default(1);
            $table->string('issue_coverage', 24)->default('unknown');
            $table->timestamp('pull_since')->nullable();
            $table->unsignedInteger('pull_next_page')->default(1);
            $table->string('pull_coverage', 24)->default('unknown');
            $table->timestamps();
            $table->unique('project_id');
        });

        Schema::create('community_snapshots', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->date('observed_on');
            $table->unsignedTinyInteger('health_percentage')->nullable();
            $table->boolean('has_code_of_conduct')->nullable();
            $table->boolean('has_contributing')->nullable();
            $table->boolean('has_issue_template')->nullable();
            $table->boolean('has_pull_request_template')->nullable();
            $table->boolean('has_license')->nullable();
            $table->boolean('has_readme')->nullable();
            $table->boolean('available')->default(true);
            $table->string('coverage_reason')->nullable();
            $table->timestamp('acquired_at');
            $table->timestamps();
            $table->unique(['project_id', 'observed_on']);
        });

        Schema::create('issue_observations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->date('observed_on');
            $table->unsignedInteger('open_issues')->nullable();
            $table->unsignedInteger('open_pull_requests')->nullable();
            $table->unsignedInteger('median_open_issue_age_hours')->nullable();
            $table->unsignedInteger('median_close_hours')->nullable();
            $table->unsignedInteger('median_open_pull_age_hours')->nullable();
            $table->string('issue_coverage', 24)->nullable();
            $table->string('pull_coverage', 24)->nullable();
            $table->timestamp('acquired_at');
            $table->timestamps();
            $table->unique(['project_id', 'observed_on']);
        });

        Schema::create('participation_observations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('account_id')->constrained('github_accounts')->cascadeOnDelete();
            $table->date('observed_on');
            $table->unsignedInteger('owned_repositories')->nullable();
            $table->unsignedInteger('commit_contributions')->nullable();
            $table->unsignedInteger('issues_reported')->nullable();
            $table->unsignedInteger('issues_closed')->nullable();
            $table->unsignedInteger('pull_requests_opened')->nullable();
            $table->unsignedInteger('reviews_submitted')->nullable();
            $table->unsignedInteger('pull_requests_merged')->nullable();
            $table->timestamp('acquired_at');
            $table->timestamps();
            $table->unique(['account_id', 'observed_on']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('participation_observations');
        Schema::dropIfExists('issue_observations');
        Schema::dropIfExists('community_snapshots');
        Schema::dropIfExists('issue_sync_cursors');
        Schema::dropIfExists('pull_request_reviews');
        Schema::dropIfExists('pull_requests');
        Schema::dropIfExists('issues');
        Schema::table('projects', function (Blueprint $table) {
            $table->dropColumn([
                'last_issue_history_check_at',
                'last_issue_history_success_at',
                'last_pull_check_at',
                'last_pull_success_at',
                'last_community_check_at',
                'last_community_success_at',
            ]);
        });
    }
};
