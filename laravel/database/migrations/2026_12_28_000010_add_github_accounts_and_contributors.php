<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('github_accounts', function (Blueprint $table) {
            $table->id();
            $table->string('provider', 32)->default('github');
            $table->string('external_id', 32);
            $table->string('login');
            $table->string('account_type', 32)->nullable();
            $table->string('html_url')->nullable();
            $table->string('avatar_url')->nullable();
            $table->timestamp('last_seen_at')->nullable();
            $table->timestamps();
            $table->unique(['provider', 'external_id']);
            $table->index('login');
        });

        Schema::table('projects', function (Blueprint $table) {
            $table->foreignId('owner_account_id')->nullable()->constrained('github_accounts')->nullOnDelete();
            $table->foreignId('creator_account_id')->nullable()->constrained('github_accounts')->nullOnDelete();
            $table->timestamp('last_contributor_check_at')->nullable();
            $table->timestamp('last_contributor_success_at')->nullable();
            $table->unsignedInteger('anonymous_contributor_remainder')->nullable();
            $table->string('contributor_coverage_reason')->nullable();
            $table->boolean('contributor_list_incomplete')->default(false);
        });

        Schema::create('project_account_roles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->foreignId('account_id')->constrained('github_accounts')->cascadeOnDelete();
            $table->string('role', 32);
            $table->timestamp('first_observed_at');
            $table->timestamps();
            $table->unique(['project_id', 'account_id', 'role']);
        });

        Schema::create('repository_contributors', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->foreignId('account_id')->constrained('github_accounts')->cascadeOnDelete();
            $table->date('observed_on');
            $table->unsignedInteger('contributions');
            $table->timestamp('acquired_at');
            $table->timestamps();
            $table->unique(['project_id', 'account_id', 'observed_on']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('repository_contributors');
        Schema::dropIfExists('project_account_roles');
        Schema::table('projects', function (Blueprint $table) {
            $table->dropConstrainedForeignId('owner_account_id');
            $table->dropConstrainedForeignId('creator_account_id');
            $table->dropColumn([
                'last_contributor_check_at',
                'last_contributor_success_at',
                'anonymous_contributor_remainder',
                'contributor_coverage_reason',
                'contributor_list_incomplete',
            ]);
        });
        Schema::dropIfExists('github_accounts');
    }
};
