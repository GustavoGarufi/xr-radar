<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\CatalogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminPagesTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_operations_pages_render_for_administrator(): void
    {
        app(CatalogSeeder::class)->seed();
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->get('/admin')
            ->assertOk()
            ->assertSee('Public site')
            ->assertSee('href="/"', false);
        $this->actingAs($admin)->get('/admin/operations')
            ->assertOk()
            ->assertSee('Public site')
            ->assertSee('href="/"', false)
            ->assertSee('Metadata freshness')
            ->assertSee('Never refreshed')
            ->assertSee('Recent runs')
            ->assertSee('fi-ta-table', false)
            ->assertSee('Discovered')
            ->assertSee('Updated')
            ->assertSee('Rejected')
            ->assertSee('Discovered totals')
            ->assertSee('Pause collection');
        $this->actingAs($admin)->get('/admin/projects')->assertOk();
        $this->actingAs($admin)->get('/admin/collection-runs')->assertOk()->assertSee('Manual run');
        $this->actingAs($admin)->get('/admin/discovery-settings')->assertOk();
        $setting = \App\Models\DiscoverySetting::query()->where('active', true)->first();
        $this->actingAs($admin)->get('/admin/discovery-settings/'.$setting->id.'/edit')
            ->assertOk()
            ->assertSee('Per page')
            ->assertSee('Search topics')
            ->assertSee('webxr');
        $this->actingAs($admin)->get('/admin/audit-events')->assertOk();
        $this->actingAs($admin)->get('/admin/source-snapshots')->assertOk();
        $this->actingAs($admin)->get('/admin/quota-cooldowns')->assertOk();
        $this->actingAs($admin)->get('/admin/categories')->assertOk();
        $this->actingAs($admin)->get('/admin/discovery-candidates')->assertOk()->assertSee('Candidates');
        $this->actingAs($admin)->get('/admin/tracked-creators')->assertOk()->assertSee('Tracked creators');
    }
}
