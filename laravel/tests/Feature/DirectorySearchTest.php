<?php

namespace Tests\Feature;

use App\Models\Project;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DirectorySearchTest extends TestCase
{
    use RefreshDatabase;

    public function test_lowercase_spider_matches_project_name_containing_spider(): void
    {
        $project = Project::query()->create([
            'provider' => 'github',
            'external_id' => '171',
            'owner' => 'MeWhenINameMyself',
            'name' => 'AmazingSpiderMan2-Quest-VR',
            'full_name' => 'MeWhenINameMyself/AmazingSpiderMan2-Quest-VR',
            'html_url' => 'https://github.com/MeWhenINameMyself/AmazingSpiderMan2-Quest-VR',
            'description' => 'The Amazing Spider-Man 2 in VR.',
            'license_spdx' => 'MIT',
            'license_status' => 'recognized',
            'visibility' => 'public',
            'provenance' => Project::PROVENANCE_LIVE,
            'first_seen_at' => now('UTC'),
        ]);

        $this->get('/projects?q=spider')
            ->assertOk()
            ->assertSee($project->full_name);

        $this->getJson('/api/v1/projects?q=spider')
            ->assertOk()
            ->assertJsonPath('data.0.full_name', $project->full_name)
            ->assertJsonPath('meta.total', 1);
    }
}
