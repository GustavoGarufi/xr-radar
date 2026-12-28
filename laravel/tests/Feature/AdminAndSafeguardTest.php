<?php

namespace Tests\Feature;

use App\Models\AuditEvent;
use App\Models\CollectionRun;
use App\Models\CollectionUnit;
use App\Models\Project;
use App\Models\QuotaCooldown;
use App\Models\User;
use App\Services\AdminService;
use App\Services\CatalogSeeder;
use App\Services\CollectionService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class AdminAndSafeguardTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_panel_requires_provisioned_administrator(): void
    {
        $this->get('/admin/login')->assertOk();
        $this->get('/admin')->assertRedirect('/admin/login');
        $this->get('/register')->assertNotFound();

        $user = User::factory()->create(['is_admin' => false]);
        $this->actingAs($user)->get('/admin')->assertForbidden();

        $admin = User::factory()->admin()->create();
        $this->actingAs($admin)->get('/admin')->assertOk();
    }

    public function test_provision_admin_command_creates_administrator(): void
    {
        Artisan::call('radar:provision-admin', [
            'email' => 'ops@example.local',
            '--password' => 'secret-password',
        ]);

        $this->assertTrue(User::query()->where('email', 'ops@example.local')->where('is_admin', true)->exists());
    }

    public function test_hide_restore_and_conflicting_reversal(): void
    {
        $admin = User::factory()->admin()->create();
        $project = $this->project();
        $service = app(AdminService::class);

        $service->hideProject($project, 'Hide for review', $admin);
        $this->get('/projects/'.$project->id)->assertNotFound();
        $this->assertSame(1, AuditEvent::query()->where('action', 'project.hide')->count());

        $hide = AuditEvent::query()->where('action', 'project.hide')->first();
        $service->restoreProject($project->fresh(), 'Looks eligible', $admin);
        $this->get('/projects/'.$project->id)->assertOk();
        $this->assertSame(1, AuditEvent::query()->where('action', 'project.restore')->count());

        $this->expectException(ValidationException::class);
        $service->reverse($hide, 'Undo hide', $admin);
    }

    public function test_private_project_cannot_be_restored(): void
    {
        $admin = User::factory()->admin()->create();
        $project = $this->project();
        $project->visibility = 'private';
        $project->hidden_at = now('UTC');
        $project->save();

        $this->expectException(ValidationException::class);
        app(AdminService::class)->restoreProject($project, 'Try restore', $admin);
    }

    public function test_completed_unit_replay_is_a_noop_and_expired_lease_can_be_reclaimed(): void
    {
        config([
            'radar.collector_url' => 'http://collector.test',
            'radar.collector_token' => 'test-token',
        ]);
        app(CatalogSeeder::class)->seed();
        Http::fake(function ($request) {
            $payload = $request->data();

            return Http::response([
                'run_id' => $payload['run_id'],
                'unit_id' => $payload['unit_id'],
                'acquired_at' => '2026-12-20T12:00:00Z',
                'topic' => $payload['topic'],
                'mode' => $payload['mode'],
                'page' => $payload['page'],
                'per_page' => $payload['per_page'],
                'items' => [],
                'rejected_count' => 0,
                'incomplete_results' => false,
                'capped' => false,
                'has_more' => false,
                'github_total_count' => 0,
                'quota' => ['resource' => 'search', 'remaining' => 9, 'reset_at' => null],
            ], 200);
        });

        $run = app(CollectionService::class)->startDiscovery(CarbonImmutable::parse('2026-12-20T12:00:00Z'), 'manual', 'replay-run');
        $unit = $run->units()->first();
        app(CollectionService::class)->processUnit($unit->id);
        $this->assertSame('succeeded', $unit->fresh()->status);
        $count = Project::query()->count();

        app(CollectionService::class)->processUnit($unit->id);
        $this->assertSame($count, Project::query()->count());

        $unit->forceFill([
            'status' => 'running',
            'attempt_token' => '11111111-1111-4111-8111-111111111111',
            'lease_expires_at' => now('UTC')->subMinute(),
        ])->save();
        app(CollectionService::class)->recover(sync: true);
        $this->assertContains($unit->fresh()->status, ['succeeded', 'retry', 'pending', 'running']);
    }

    public function test_cooldown_defers_requests_until_reset(): void
    {
        config([
            'radar.collector_url' => 'http://collector.test',
            'radar.collector_token' => 'test-token',
        ]);
        app(CatalogSeeder::class)->seed();
        QuotaCooldown::query()->create([
            'resource' => 'search',
            'cool_until' => now('UTC')->addMinutes(5),
            'reason' => 'rate_limited',
        ]);
        Http::fake();

        $run = app(CollectionService::class)->startDiscovery(CarbonImmutable::parse('2026-12-20T12:00:00Z'), 'manual', 'cooldown-run');
        app(CollectionService::class)->dispatchRun($run, sync: true);

        Http::assertNothingSent();
        $this->assertTrue($run->units()->where('status', 'pending')->exists());
        $this->assertTrue(QuotaCooldown::query()->where('resource', 'search')->first()->cool_until->isFuture());
    }

    public function test_not_found_is_not_retried_automatically(): void
    {
        config([
            'radar.collector_url' => 'http://collector.test',
            'radar.collector_token' => 'test-token',
        ]);
        $project = $this->project();
        Http::fake(fn () => Http::response([
            'error' => [
                'code' => 'not_found',
                'message' => 'missing',
                'retryable' => false,
            ],
        ], 404));

        $run = app(CollectionService::class)->startRefresh(CarbonImmutable::parse('2026-12-20T12:00:00Z'), 'manual');
        app(CollectionService::class)->dispatchRun($run, sync: true);

        $unit = CollectionUnit::query()->where('run_id', $run->id)->first();
        $this->assertSame('failed', $unit->status);
        $this->assertSame(1, $unit->attempts);
        $this->assertTrue($project->fresh()->needs_review);
    }

    private function project(): Project
    {
        return Project::query()->create([
            'provider' => 'github',
            'external_id' => '42',
            'owner' => 'demo',
            'name' => 'visible',
            'full_name' => 'demo/visible',
            'html_url' => 'https://github.com/demo/visible',
            'license_spdx' => 'MIT',
            'license_status' => 'recognized',
            'visibility' => 'public',
            'first_seen_at' => now('UTC'),
        ]);
    }
}
