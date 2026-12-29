<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('github_accounts', function (Blueprint $table) {
            $table->timestamp('last_profile_check_at')->nullable();
            $table->timestamp('last_profile_success_at')->nullable();
        });

        Schema::create('tracked_creators', function (Blueprint $table) {
            $table->id();
            $table->foreignId('account_id')->constrained('github_accounts')->cascadeOnDelete();
            $table->string('note', 240)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique('account_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tracked_creators');
        Schema::table('github_accounts', function (Blueprint $table) {
            $table->dropColumn(['last_profile_check_at', 'last_profile_success_at']);
        });
    }
};
