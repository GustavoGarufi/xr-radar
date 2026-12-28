<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('collection_domains', function (Blueprint $table) {
            $table->string('domain', 32)->primary();
            $table->string('job', 32);
            $table->boolean('paused')->default(false);
            $table->unsignedInteger('interval_minutes');
            $table->timestamp('last_success_at')->nullable();
            $table->timestamp('last_attempt_at')->nullable();
            $table->uuid('last_run_id')->nullable();
            $table->string('last_status', 24)->nullable();
            $table->unsignedInteger('consecutive_failures')->default(0);
            $table->timestamp('retry_after')->nullable();
            $table->timestamp('next_due_at')->nullable();
            $table->timestamps();
        });

        Schema::table('collection_runs', function (Blueprint $table) {
            $table->unsignedInteger('core_budget_used')->default(0);
            $table->unsignedInteger('search_budget_used')->default(0);
        });
    }

    public function down(): void
    {
        Schema::table('collection_runs', function (Blueprint $table) {
            $table->dropColumn(['core_budget_used', 'search_budget_used']);
        });
        Schema::dropIfExists('collection_domains');
    }
};
