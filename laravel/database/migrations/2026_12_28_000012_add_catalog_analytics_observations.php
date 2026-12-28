<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('catalog_language_observations', function (Blueprint $table) {
            $table->id();
            $table->date('observed_on');
            $table->string('language', 100);
            $table->unsignedInteger('project_count');
            $table->unsignedInteger('visible_count');
            $table->unsignedInteger('contributing_project_count');
            $table->unsignedInteger('new_cohort_count');
            $table->unsignedInteger('historical_cohort_count');
            $table->timestamps();
            $table->unique(['observed_on', 'language']);
        });

        Schema::create('catalog_category_observations', function (Blueprint $table) {
            $table->id();
            $table->date('observed_on');
            $table->foreignId('category_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('project_count');
            $table->unsignedInteger('visible_count');
            $table->unsignedInteger('contributing_project_count');
            $table->unsignedInteger('new_cohort_count');
            $table->unsignedInteger('historical_cohort_count');
            $table->timestamps();
            $table->unique(['observed_on', 'category_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('catalog_category_observations');
        Schema::dropIfExists('catalog_language_observations');
    }
};
