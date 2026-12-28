<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('projects', function (Blueprint $table) {
            $table->timestamp('last_language_check_at')->nullable();
            $table->timestamp('last_language_success_at')->nullable();
        });

        Schema::create('project_languages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->string('name', 100);
            $table->unsignedBigInteger('bytes');
            $table->unsignedSmallInteger('position')->default(0);
            $table->timestamps();
            $table->unique(['project_id', 'name']);
            $table->index(['name', 'project_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('project_languages');
        Schema::table('projects', function (Blueprint $table) {
            $table->dropColumn(['last_language_check_at', 'last_language_success_at']);
        });
    }
};
