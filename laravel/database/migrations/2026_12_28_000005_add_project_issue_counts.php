<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('projects', function (Blueprint $table) {
            $table->unsignedInteger('open_issue_count')->nullable();
            $table->unsignedInteger('open_bug_count')->nullable();
            $table->timestamp('last_issue_check_at')->nullable();
            $table->timestamp('last_issue_success_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('projects', function (Blueprint $table) {
            $table->dropColumn([
                'open_issue_count',
                'open_bug_count',
                'last_issue_check_at',
                'last_issue_success_at',
            ]);
        });
    }
};
