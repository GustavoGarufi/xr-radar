<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Known fixture leftovers used only as a one-time classification aid.
     * Runtime isolation uses projects.provenance, not these IDs.
     *
     * @var list<string>
     */
    private array $fixtureExternalIds = [
        '91001', '91002', '91003', '91004', '91005',
        '91006', '91007', '91008', '91009', '91010',
        '91011', '91012', '91013', '91014', '91015',
    ];

    public function up(): void
    {
        Schema::table('projects', function (Blueprint $table) {
            $table->string('provenance', 16)->default('live');
            $table->index('provenance');
        });

        DB::table('projects')
            ->whereIn('external_id', $this->fixtureExternalIds)
            ->update(['provenance' => 'fixture']);

        DB::table('projects')
            ->whereNotIn('external_id', $this->fixtureExternalIds)
            ->update(['provenance' => 'live']);
    }

    public function down(): void
    {
        Schema::table('projects', function (Blueprint $table) {
            $table->dropIndex(['provenance']);
            $table->dropColumn('provenance');
        });
    }
};
