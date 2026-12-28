<?php

namespace Tests\Feature;

use App\Models\Observation;
use App\Models\ObservationLanguageSnapshot;
use App\Models\Project;
use App\Services\ProjectImporter;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LanguageSnapshotTest extends TestCase
{
    use RefreshDatabase;

    public function test_languages_after_the_days_observation_write_a_same_day_snapshot(): void
    {
        $project = $this->project('after-observation', '4001');
        $importer = app(ProjectImporter::class);

        $importer->importRepository($this->repository($project), '2026-12-20T03:00:00Z');
        $this->assertSame(1, Observation::query()->count());
        $this->assertSame(0, ObservationLanguageSnapshot::query()->count());

        $importer->importLanguages($project->fresh(), [
            ['name' => 'JavaScript', 'bytes' => 800],
            ['name' => 'HTML', 'bytes' => 200],
        ], '2026-12-20T04:30:00Z');

        $observation = Observation::query()->first();
        $this->assertSame('2026-12-20', $observation->observed_on->toDateString());
        $this->assertSame(2, $observation->languageSnapshots()->count());
        $this->assertSame(
            ['JavaScript' => 800, 'HTML' => 200],
            $observation->languageSnapshots()->orderBy('position')->pluck('bytes', 'name')->all(),
        );
        $this->assertSame(2, ObservationLanguageSnapshot::query()->count());
    }

    public function test_languages_before_the_days_observation_snapshot_when_the_observation_is_created(): void
    {
        $project = $this->project('before-observation', '4002');
        $importer = app(ProjectImporter::class);

        $importer->importLanguages($project, [
            ['name' => 'C#', 'bytes' => 500],
            ['name' => 'ShaderLab', 'bytes' => 50],
        ], '2026-12-20T04:30:00Z');

        $this->assertSame(0, Observation::query()->count());
        $this->assertSame(0, ObservationLanguageSnapshot::query()->count());
        $this->assertSame(2, $project->fresh()->languages()->count());

        $importer->importRepository($this->repository($project), '2026-12-20T12:00:00Z');

        $observation = Observation::query()->first();
        $this->assertSame(1, Observation::query()->count());
        $this->assertSame(2, $observation->languageSnapshots()->count());
        $this->assertSame(
            ['C#' => 500, 'ShaderLab' => 50],
            $observation->languageSnapshots()->orderBy('position')->pluck('bytes', 'name')->all(),
        );
    }

    public function test_same_day_language_replay_replaces_the_snapshot_without_duplicating_rows(): void
    {
        $project = $this->project('replay-languages', '4003');
        $importer = app(ProjectImporter::class);

        $importer->importRepository($this->repository($project), '2026-12-20T03:00:00Z');
        $importer->importLanguages($project->fresh(), [
            ['name' => 'JavaScript', 'bytes' => 800],
            ['name' => 'HTML', 'bytes' => 200],
        ], '2026-12-20T04:30:00Z');

        $importer->importLanguages($project->fresh(), [
            ['name' => 'JavaScript', 'bytes' => 900],
            ['name' => 'CSS', 'bytes' => 100],
        ], '2026-12-20T16:00:00Z');

        $observation = Observation::query()->first();
        $this->assertSame(1, Observation::query()->count());
        $this->assertSame(2, ObservationLanguageSnapshot::query()->count());
        $this->assertSame(2, $observation->languageSnapshots()->count());
        $this->assertSame(
            ['JavaScript' => 900, 'CSS' => 100],
            $observation->languageSnapshots()->orderBy('position')->pluck('bytes', 'name')->all(),
        );
        $this->assertFalse($observation->languageSnapshots()->where('name', 'HTML')->exists());
    }

    public function test_days_without_an_observation_stay_gaps(): void
    {
        $project = $this->project('gappy-languages', '4004');
        $importer = app(ProjectImporter::class);

        $importer->importRepository($this->repository($project), '2026-12-19T12:00:00Z');
        $importer->importLanguages($project->fresh(), [
            ['name' => 'Python', 'bytes' => 300],
        ], '2026-12-20T04:30:00Z');

        $this->assertSame(1, Observation::query()->count());
        $this->assertSame('2026-12-19', Observation::query()->first()->observed_on->toDateString());
        $this->assertSame(0, ObservationLanguageSnapshot::query()->count());
        $this->assertFalse(Observation::query()->whereDate('observed_on', '2026-12-20')->exists());

        $importer->importRepository($this->repository($project, stars: 4), '2026-12-21T12:00:00Z');

        $this->assertSame(2, Observation::query()->count());
        $this->assertFalse(Observation::query()->whereDate('observed_on', '2026-12-20')->exists());
        $later = Observation::query()->whereDate('observed_on', '2026-12-21')->first();
        $this->assertNotNull($later);
        $this->assertSame(1, $later->languageSnapshots()->count());
        $this->assertSame(0, Observation::query()->whereDate('observed_on', '2026-12-19')->first()->languageSnapshots()->count());
        $this->assertSame(1, ObservationLanguageSnapshot::query()->count());
    }

    public function test_snapshot_rows_keep_the_observation_and_name_unique_constraint(): void
    {
        $project = $this->project('unique-snapshot', '4005');
        $importer = app(ProjectImporter::class);

        $importer->importRepository($this->repository($project), '2026-12-20T03:00:00Z');
        $importer->importLanguages($project->fresh(), [
            ['name' => 'Rust', 'bytes' => 120],
        ], '2026-12-20T04:30:00Z');

        $observation = Observation::query()->first();
        $this->assertSame(1, ObservationLanguageSnapshot::query()->count());

        $this->expectException(QueryException::class);
        ObservationLanguageSnapshot::query()->create([
            'observation_id' => $observation->id,
            'name' => 'Rust',
            'bytes' => 999,
            'position' => 1,
        ]);
    }

    private function project(string $name, string $externalId): Project
    {
        return Project::query()->create([
            'provider' => 'github',
            'external_id' => $externalId,
            'owner' => 'demo',
            'name' => $name,
            'full_name' => 'demo/'.$name,
            'html_url' => 'https://github.com/demo/'.$name,
            'license_spdx' => 'MIT',
            'license_status' => 'recognized',
            'visibility' => 'public',
            'provenance' => Project::PROVENANCE_LIVE,
            'stars' => 1,
            'first_seen_at' => '2026-12-13T12:00:00Z',
            'last_observed_at' => '2026-12-19T12:00:00Z',
        ]);
    }

    private function repository(Project $project, int $stars = 1): array
    {
        return [
            'external_id' => $project->external_id,
            'full_name' => $project->full_name,
            'owner' => $project->owner,
            'name' => $project->name,
            'html_url' => $project->html_url,
            'description' => 'Language snapshot fixture',
            'language' => 'JavaScript',
            'license_spdx' => 'MIT',
            'topics' => [],
            'stars' => $stars,
            'forks' => 0,
            'open_issues' => 0,
            'created_at' => '2026-12-13T12:00:00Z',
            'pushed_at' => '2026-12-19T16:20:00Z',
            'updated_at' => '2026-12-19T16:20:00Z',
            'archived' => false,
            'fork' => false,
            'visibility' => 'public',
        ];
    }
}
