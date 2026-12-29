<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('github_accounts', function (Blueprint $table) {
            $table->string('identity_classification', 32)->nullable()->after('account_type');
            $table->string('classification_source', 64)->nullable();
            $table->string('classification_confidence', 16)->nullable();
            $table->text('classification_evidence')->nullable();
            $table->timestamp('classification_verified_at')->nullable();
            $table->string('classification_override', 32)->nullable();
            $table->string('classification_override_reason', 255)->nullable();
            $table->timestamp('classification_override_at')->nullable();
            $table->boolean('ai_assisted')->nullable();
            $table->boolean('automated_contributions')->nullable();
            $table->index('identity_classification');
        });

        Schema::create('account_identity_registry', function (Blueprint $table) {
            $table->id();
            $table->string('provider', 32)->default('github');
            $table->string('external_id', 32);
            $table->string('classification', 32);
            $table->string('source', 64);
            $table->string('confidence', 16);
            $table->text('evidence');
            $table->timestamp('verified_at')->nullable();
            $table->timestamps();
            $table->unique(['provider', 'external_id']);
        });

        Schema::create('account_activity_evidence', function (Blueprint $table) {
            $table->id();
            $table->foreignId('account_id')->constrained('github_accounts')->cascadeOnDelete();
            $table->foreignId('project_id')->nullable()->constrained()->nullOnDelete();
            $table->string('kind', 32);
            $table->string('source', 64);
            $table->text('evidence');
            $table->string('commit_sha', 64)->nullable();
            $table->timestamp('observed_at');
            $table->timestamps();
            $table->index(['account_id', 'kind']);
        });

        $now = now();
        foreach (config('radar.account_identity_registry', []) as $entry) {
            $externalId = (string) ($entry['external_id'] ?? '');
            $classification = (string) ($entry['classification'] ?? '');
            if ($externalId === '' || $classification === '') {
                continue;
            }
            \Illuminate\Support\Facades\DB::table('account_identity_registry')->updateOrInsert(
                ['provider' => 'github', 'external_id' => $externalId],
                [
                    'classification' => $classification,
                    'source' => 'verified_registry',
                    'confidence' => 'high',
                    'evidence' => (string) ($entry['evidence'] ?? 'Verified automation identity.'),
                    'verified_at' => $now,
                    'created_at' => $now,
                    'updated_at' => $now,
                ],
            );
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('account_activity_evidence');
        Schema::dropIfExists('account_identity_registry');
        Schema::table('github_accounts', function (Blueprint $table) {
            $table->dropIndex(['identity_classification']);
            $table->dropColumn([
                'identity_classification',
                'classification_source',
                'classification_confidence',
                'classification_evidence',
                'classification_verified_at',
                'classification_override',
                'classification_override_reason',
                'classification_override_at',
                'ai_assisted',
                'automated_contributions',
            ]);
        });
    }
};
