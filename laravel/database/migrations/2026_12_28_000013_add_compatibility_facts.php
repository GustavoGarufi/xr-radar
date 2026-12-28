<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('projects', function (Blueprint $table) {
            $table->timestamp('last_compatibility_check_at')->nullable();
            $table->timestamp('last_compatibility_success_at')->nullable();
            $table->string('compatibility_coverage', 32)->nullable();
        });

        Schema::create('compatibility_facts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->string('fact_kind', 32);
            $table->string('normalized_value', 80);
            $table->string('display_value', 80);
            $table->string('source_path', 240);
            $table->string('source_url', 500);
            $table->string('excerpt', 240);
            $table->timestamp('observed_at');
            $table->timestamps();
            $table->unique(['project_id', 'fact_kind', 'normalized_value', 'source_path'], 'compatibility_facts_unique');
            $table->index(['project_id', 'fact_kind']);
        });

        Schema::create('compatibility_observations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->date('observed_on');
            $table->string('coverage_reason', 32)->nullable();
            $table->unsignedInteger('fact_count')->default(0);
            $table->json('fact_keys');
            $table->timestamp('acquired_at');
            $table->timestamps();
            $table->unique(['project_id', 'observed_on']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('compatibility_observations');
        Schema::dropIfExists('compatibility_facts');
        Schema::table('projects', function (Blueprint $table) {
            $table->dropColumn([
                'last_compatibility_check_at',
                'last_compatibility_success_at',
                'compatibility_coverage',
            ]);
        });
    }
};
