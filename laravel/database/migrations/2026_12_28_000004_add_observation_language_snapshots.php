<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('observation_language_snapshots', function (Blueprint $table) {
            $table->id();
            $table->foreignId('observation_id')->constrained()->cascadeOnDelete();
            $table->string('name', 100);
            $table->unsignedBigInteger('bytes');
            $table->unsignedSmallInteger('position')->default(0);
            $table->timestamps();
            $table->unique(['observation_id', 'name']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('observation_language_snapshots');
    }
};
