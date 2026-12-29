<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('issues', function (Blueprint $table) {
            $table->json('assignees')->nullable();
            $table->unsignedInteger('assignee_count')->nullable();
            $table->unsignedInteger('comment_count')->nullable();
        });

        Schema::table('projects', function (Blueprint $table) {
            $table->string('parent_external_id', 32)->nullable();
            $table->string('parent_full_name', 200)->nullable();
            $table->string('source_external_id', 32)->nullable();
            $table->string('source_full_name', 200)->nullable();
            $table->timestamp('last_fork_list_check_at')->nullable();
            $table->timestamp('last_fork_list_success_at')->nullable();
            $table->string('fork_list_coverage', 20)->nullable();
            $table->boolean('fork_list_incomplete')->default(false);
        });

        Schema::create('repository_forks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->string('external_id', 32);
            $table->string('full_name', 200);
            $table->string('owner', 100);
            $table->string('owner_external_id', 32)->nullable();
            $table->string('html_url');
            $table->string('description', 500)->nullable();
            $table->unsignedInteger('stars')->nullable();
            $table->unsignedInteger('forks')->nullable();
            $table->timestamp('github_created_at');
            $table->timestamp('pushed_at')->nullable();
            $table->timestamp('github_updated_at')->nullable();
            $table->boolean('archived')->default(false);
            $table->string('default_branch', 100)->nullable();
            $table->string('parent_external_id', 32)->nullable();
            $table->string('parent_full_name', 200)->nullable();
            $table->string('source_external_id', 32)->nullable();
            $table->string('source_full_name', 200)->nullable();
            $table->timestamp('acquired_at');
            $table->timestamps();
            $table->unique(['project_id', 'external_id']);
            $table->index(['project_id', 'pushed_at']);
        });

        $labels = new \App\Services\ContributionLabels;
        foreach (\Illuminate\Support\Facades\DB::table('issues')->select('id', 'labels')->cursor() as $issue) {
            $decoded = json_decode((string) $issue->labels, true);
            $list = is_array($decoded) ? $decoded : [];
            \Illuminate\Support\Facades\DB::table('issues')->where('id', $issue->id)->update([
                'opportunity' => $labels::isOpportunity($list),
            ]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('repository_forks');
        Schema::table('projects', function (Blueprint $table) {
            $table->dropColumn([
                'parent_external_id',
                'parent_full_name',
                'source_external_id',
                'source_full_name',
                'last_fork_list_check_at',
                'last_fork_list_success_at',
                'fork_list_coverage',
                'fork_list_incomplete',
            ]);
        });
        Schema::table('issues', function (Blueprint $table) {
            $table->dropColumn(['assignees', 'assignee_count', 'comment_count']);
        });
    }
};
