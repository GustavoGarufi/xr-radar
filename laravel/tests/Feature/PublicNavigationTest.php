<?php

namespace Tests\Feature;

use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PublicNavigationTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_public_pages_omit_admin_and_keep_direct_admin_login(): void
    {
        $overview = $this->get('/')->assertOk()->getContent();
        $this->assertNavOmitsAdmin($overview);
        $this->assertStringContainsString('data-icon="layout-dashboard"', $overview);
        $this->assertStringContainsString('data-icon="circle-help"', $overview);
        $this->assertStringContainsString('data-icon="compass"', $overview);
        $this->assertStringContainsString('data-icon="folder-git-2"', $overview);
        $this->assertStringContainsString('data-icon="users-round"', $overview);

        $this->get('/admin/login')->assertOk();
        $this->get('/admin')->assertRedirect('/admin/login');
        $this->get('/register')->assertNotFound();
    }

    public function test_authenticated_regular_user_does_not_see_admin_in_public_nav(): void
    {
        $user = User::factory()->create(['is_admin' => false]);

        $overview = $this->actingAs($user)->get('/')->assertOk()->getContent();
        $this->assertNavOmitsAdmin($overview);
        $this->actingAs($user)->get('/admin')->assertForbidden();
        $this->assertFalse($user->canAccessPanel(Filament::getPanel('admin')));
    }

    public function test_administrator_sees_admin_across_public_pages_until_logout_or_revocation(): void
    {
        $admin = User::factory()->admin()->create();

        foreach (['/', '/projects', '/library', '/get-started'] as $path) {
            $html = $this->actingAs($admin)->get($path)->assertOk()->getContent();
            $this->assertNavIncludesAdmin($html);
        }

        $this->actingAs($admin)->get('/admin')->assertOk();

        $this->actingAs($admin)->post('/admin/logout')->assertRedirect();
        $this->assertGuest();
        $this->assertNavOmitsAdmin($this->get('/')->assertOk()->getContent());

        $admin->forceFill(['is_admin' => false])->save();
        $demoted = $admin->fresh();
        $this->assertFalse($demoted->canAccessPanel(Filament::getPanel('admin')));
        $this->assertNavOmitsAdmin($this->actingAs($demoted)->get('/projects')->assertOk()->getContent());
        $this->actingAs($demoted)->get('/admin')->assertForbidden();
    }

    public function test_library_tabs_keep_existing_labels_with_icons(): void
    {
        $this->get('/library')
            ->assertOk()
            ->assertSee('Starred projects')
            ->assertSee('Watched projects')
            ->assertSee('Followed accounts')
            ->assertSee('Saved searches')
            ->assertSee('Feed')
            ->assertSee('data-icon="star"', false)
            ->assertSee('data-icon="eye"', false)
            ->assertSee('data-icon="rss"', false);
    }

    private function assertNavOmitsAdmin(string $html): void
    {
        $nav = $this->primaryNav($html);
        $this->assertStringNotContainsString('aria-label="Admin"', $nav);
        $this->assertStringNotContainsString('href="/admin"', $nav);
        $this->assertStringContainsString('aria-label="Get started"', $nav);
    }

    private function assertNavIncludesAdmin(string $html): void
    {
        $nav = $this->primaryNav($html);
        $this->assertStringContainsString('aria-label="Admin"', $nav);
        $this->assertStringContainsString('href="/admin"', $nav);
        $this->assertStringContainsString('data-icon="shield-check"', $nav);
    }

    private function primaryNav(string $html): string
    {
        $start = strpos($html, 'aria-label="Primary"');
        $end = $start === false ? false : strpos($html, '</nav>', $start);
        $this->assertNotFalse($start);
        $this->assertNotFalse($end);

        return substr($html, $start, $end - $start);
    }
}
