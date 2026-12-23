<?php

namespace Tests\Feature;

use App\Models\Notification;
use App\Models\Tenant;
use App\Models\UsageLog;
use App\Models\User;
use App\Models\Webhook;
use App\Models\WebhookDelivery;
use App\Services\MonitoringService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class MonitoringTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(\DatabaseSeeder::class);
    }

    private function tenantWithAdmin(): array
    {
        $tenant = Tenant::create(['name' => '监控测试', 'code' => 'MON'.rand(1000, 9999), 'quota' => 100]);
        $admin = User::factory()->create(['tenant_id' => $tenant->id]);
        $admin->assignRole('super_admin');

        return [$tenant, $admin];
    }

    public function test_dashboard_snapshot_aggregates_tasks_cost_and_providers(): void
    {
        [$tenant] = $this->tenantWithAdmin();

        \App\Models\Task::create([
            'task_no' => \App\Services\NoGenerator::taskNo(),
            'tenant_id' => $tenant->id, 'capability_code' => 'cutout',
            'status' => 'succeeded', 'duration_ms' => 1200, 'cost' => 0.25,
            'max_retries' => 1, 'idempotency_key' => 'IDEM'.uniqid(),
        ]);

        UsageLog::create([
            'tenant_id' => $tenant->id, 'capability_code' => 'cutout',
            'ai_provider_id' => 1, 'model_id' => 'mock-v1',
            'cost' => 0.25, 'charge' => 0, 'duration_ms' => 1200,
            'success' => true, 'stat_date' => today(),
        ]);

        $snapshot = app(MonitoringService::class)->snapshot($tenant->id, 24);

        $this->assertSame(1, $snapshot['tasks']['total']);
        $this->assertSame(1.0, $snapshot['tasks']['success_rate']);
        $this->assertSame(0.25, $snapshot['tasks']['ai_cost']);
        $this->assertNotEmpty($snapshot['providers']);
    }

    public function test_low_success_rate_triggers_alert_and_webhook(): void
    {
        config(['monitor.min_sample' => 2, 'monitor.success_rate_min' => 0.9, 'monitor.failure_count_max' => 2]);
        [$tenant] = $this->tenantWithAdmin();

        $webhook = Webhook::create([
            'tenant_id' => $tenant->id, 'name' => '告警回调',
            'url' => 'https://example.com/hook', 'secret' => 's',
            'events' => ['monitor.alert'], 'status' => 'active',
        ]);
        Http::fake(['example.com/hook' => Http::response('ok', 200)]);

        foreach (['succeeded', 'failed', 'failed', 'failed'] as $status) {
            UsageLog::create([
                'tenant_id' => $tenant->id, 'capability_code' => 'cutout',
                'ai_provider_id' => 1, 'model_id' => 'mock-v1',
                'cost' => 0.01, 'charge' => 0, 'success' => $status === 'succeeded',
                'stat_date' => today(),
            ]);
            \App\Models\Task::create([
                'task_no' => \App\Services\NoGenerator::taskNo(),
                'tenant_id' => $tenant->id,
                'capability_code' => 'cutout',
                'status' => $status,
                'max_retries' => 1,
                'idempotency_key' => 'IDEM'.uniqid(),
            ]);
        }

        $triggered = app(MonitoringService::class)->checkAlerts($tenant->id);

        $this->assertContains('low_success_rate', $triggered);
        $this->assertContains('high_failure_count', $triggered);
        $this->assertDatabaseHas('notifications', [
            'tenant_id' => $tenant->id, 'type' => 'monitor_alert',
        ]);
        $this->assertDatabaseHas('webhook_deliveries', [
            'webhook_id' => $webhook->id, 'event' => 'monitor.alert', 'status' => 'success',
        ]);

        // 1 小时内重复检查不应重复告警
        $this->assertSame([], app(MonitoringService::class)->checkAlerts($tenant->id));
    }

    public function test_retry_failed_webhooks_command_redelivers(): void
    {
        [$tenant] = $this->tenantWithAdmin();
        $webhook = Webhook::create([
            'tenant_id' => $tenant->id, 'name' => '回调',
            'url' => 'https://example.com/hook', 'secret' => 's',
            'events' => ['batch.completed'], 'status' => 'active',
        ]);
        $delivery = WebhookDelivery::create([
            'webhook_id' => $webhook->id, 'tenant_id' => $tenant->id,
            'event' => 'batch.completed', 'payload' => ['batch_no' => 'B1'],
            'url' => $webhook->url, 'status' => 'failed',
            'next_retry_at' => now()->subMinute(),
        ]);

        Http::fake(['example.com/hook' => Http::response('ok', 200)]);
        $this->artisan('webhook:retry-failed')->assertExitCode(0);

        $this->assertSame('success', $delivery->fresh()->status);
    }

    public function test_dashboard_api_requires_report_permission(): void
    {
        [$tenant, $admin] = $this->tenantWithAdmin();

        $this->actingAs($admin, 'sanctum')->getJson('/api/v1/admin/dashboard')
            ->assertOk()->assertJsonStructure(['tasks' => ['total', 'success_rate', 'ai_cost'], 'providers']);

        $retoucher = User::factory()->create(['tenant_id' => $tenant->id]);
        $retoucher->assignRole('retoucher');
        $this->actingAs($retoucher, 'sanctum')->getJson('/api/v1/admin/dashboard')
            ->assertForbidden();
    }
}
