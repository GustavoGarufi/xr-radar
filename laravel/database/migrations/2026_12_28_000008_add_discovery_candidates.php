<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('discovery_candidates', function (Blueprint $table) {
            $table->id();
            $table->string('provider', 32)->default('github');
            $table->string('external_id', 32);
            $table->string('provenance', 16);
            $table->string('status', 16)->default('pending');
            $table->string('source', 32);
            $table->string('source_key', 160);
            $table->string('full_name')->nullable();
            $table->string('owner')->nullable();
            $table->string('name')->nullable();
            $table->text('description')->nullable();
            $table->json('topics')->nullable();
            $table->json('relevance_signals')->nullable();
            $table->json('sources')->nullable();
            $table->string('rejection_reason')->nullable();
            $table->foreignId('project_id')->nullable()->constrained()->nullOnDelete();
            $table->uuid('last_run_id')->nullable();
            $table->timestamp('first_seen_at');
            $table->timestamp('last_seen_at');
            $table->timestamps();
            $table->unique(['provider', 'external_id']);
            $table->index(['status', 'provenance']);
        });

        Schema::create('discovery_partitions', function (Blueprint $table) {
            $table->id();
            $table->string('source_key', 160);
            $table->string('source', 32);
            $table->text('query_base');
            $table->string('mode', 16);
            $table->string('topic', 50);
            $table->date('range_start');
            $table->date('range_end');
            $table->string('status', 16)->default('pending');
            $table->unsignedInteger('github_total_count')->nullable();
            $table->uuid('last_run_id')->nullable();
            $table->timestamps();
            $table->unique(['source_key', 'range_start', 'range_end']);
            $table->index(['status', 'source_key']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('discovery_partitions');
        Schema::dropIfExists('discovery_candidates');
    }
};
