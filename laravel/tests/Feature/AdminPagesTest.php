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

        $this->actingAs($admin)->get('/admin')->assertOk();
        $this->actingAs($admin)->get('/admin/operations')
            ->assertOk()
            ->assertSee('Recent runs')
            ->assertSee('fi-ta-table', false)
            ->assertSee('Discovered')
            ->assertSee('Updated')
            ->assertSee('Rejected');
        $this->actingAs($admin)->get('/admin/projects')->assertOk();
        $this->actingAs($admin)->get('/admin/collection-runs')->assertOk()->assertSee('Manual run');
        $this->actingAs($admin)->get('/admin/discovery-settings')->assertOk();
        $setting = \App\Models\DiscoverySetting::query()->where('active', true)->first();
        $this->actingAs($admin)->get('/admin/discovery-settings/'.$setting->id.'/edit')->assertOk()->assertSee('Per page');
        $this->actingAs($admin)->get('/admin/audit-events')->assertOk();
        $this->actingAs($admin)->get('/admin/source-snapshots')->assertOk();
        $this->actingAs($admin)->get('/admin/quota-cooldowns')->assertOk();
        $this->actingAs($admin)->get('/admin/categories')->assertOk();
    }
}
