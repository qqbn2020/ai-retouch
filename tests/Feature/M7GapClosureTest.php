<?php

namespace Tests\Feature;

use App\Models\ApiClient;
use App\Models\AuditLog;
use App\Models\Batch;
use App\Models\Image;
use App\Models\Task;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Webhook;
use App\Services\CredentialService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * M7 缺口补齐验收：开放平台核心接口、任务监控、审计、用量、能力字典与批次协作。
 */
class M7GapClosureTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(\Database\Seeders\DatabaseSeeder::class);
        config(['ai.gateway.retry_backoff_ms' => 0]);
        \Illuminate\Support\Facades\Cache::flush();
        Http::fake(['*' => Http::response('ok', 200)]);
    }

    private function tenant(): Tenant
    {
        return Tenant::firstOrCreate(['code' => 'M7TEST'], ['name' => 'M7 测试租户', 'quota' => 10000]);
    }

    private function client(Tenant $tenant, array $scopes = ['*']): array
    {
        $secret = 'm7_secret_key_123456';
        $client = ApiClient::create([
            'tenant_id' => $tenant->id,
            'name' => 'M7 对接方',
            'app_key' => 'ak_m7_'.uniqid(),
            'app_secret_encrypted' => app(CredentialService::class)->encryptString($secret),
            'scopes' => $scopes,
            'status' => 'active',
        ]);

        return [$client, $secret];
    }

    private function signedHeaders(ApiClient $client, string $secret, string $method, string $path, string $body = '', array $extra = []): array
    {
        $timestamp = (string) time();
        $nonce = bin2hex(random_bytes(8));
        $canonical = implode("\n", [$method, $path, $timestamp, $nonce, hash('sha256', $body)]);

        return array_merge([
            'HTTP_X_AIGC_KEY' => $client->app_key,
            'HTTP_X_AIGC_TIMESTAMP' => $timestamp,
            'HTTP_X_AIGC_NONCE' => $nonce,
            'HTTP_X_AIGC_SIGNATURE' => hash_hmac('sha256', $canonical, $secret),
            'CONTENT_TYPE' => 'application/json',
        ], $extra);
    }

    private function signedCall(ApiClient $client, string $secret, string $method, string $path, array $payload = [], array $extra = [])
    {
        $body = $payload ? json_encode($payload, JSON_UNESCAPED_UNICODE) : '';

        return $this->call($method, '/'.$path, [], [], [],
            $this->signedHeaders($client, $secret, $method, $path, $body, $extra), $body);
    }

    private function admin(Tenant $tenant): User
    {
        $user = User::factory()->create(['tenant_id' => $tenant->id, 'status' => 'active']);
        $user->assignRole('super_admin');

        return $user;
    }

    public function test_open_api_upload_create_task_idempotency_quota_and_webhook(): void
    {
        Storage::fake('local');
        $tenant = $this->tenant();
        [$client, $secret] = $this->client($tenant);
        Webhook::create([
            'tenant_id' => $tenant->id,
            'name' => 'M7 事件订阅',
            'url' => 'https://example.com/m7',
            'secret' => 'm7hook',
            'events' => ['task.succeeded', 'task.failed', 'batch.completed', 'quota.low'],
            'status' => 'active',
        ]);

        // 1x1 PNG，base64 上传
        $png = base64_encode(base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVQIHWP4z8DwHwAFAAH/q842iQAAAABJRU5ErkJggg=='));
        $upload = $this->signedCall($client, $secret, 'POST', 'api/v1/open/v1/images', [
            'image_base64' => $png, 'filename' => 'test.png',
        ])->assertCreated();
        $imageId = $upload->json('image_id');
        $this->assertNotNull($imageId);
        $this->assertNotEmpty($upload->json('image_url'));

        // 单任务异步受理 + 幂等键（sync 队列下 Job 立即执行）
        $path = 'api/v1/open/v1/tasks';
        $resp = $this->signedCall($client, $secret, 'POST', $path, [
            'capability' => 'cutout', 'image_id' => $imageId,
        ], ['HTTP_X_AIGC_IDEMPOTENCY_KEY' => 'm7-req-001'])->assertCreated();
        $this->assertSame('queued', $resp->json('status'));
        $taskNo = $resp->json('task_no');
        $this->assertSame('succeeded', Task::where('task_no', $taskNo)->firstOrFail()->status);

        // task.succeeded 事件已投递
        $this->assertSame(1, \App\Models\WebhookDelivery::where('event', 'task.succeeded')->count());

        // 同幂等键重复提交不产生新任务
        $again = $this->signedCall($client, $secret, 'POST', $path, [
            'capability' => 'cutout', 'image_id' => $imageId,
        ], ['HTTP_X_AIGC_IDEMPOTENCY_KEY' => 'm7-req-001'])->assertOk();
        $this->assertTrue($again->json('idempotent'));
        $this->assertSame($taskNo, $again->json('task_no'));
        $this->assertSame(1, Task::where('client_request_id', 'm7-req-001')->count());

        $this->signedCall($client, $secret, 'GET', "api/v1/open/v1/tasks/{$taskNo}")
            ->assertOk()->assertJsonPath('status', 'succeeded');
        $this->signedCall($client, $secret, 'GET', 'api/v1/open/v1/quota')
            ->assertOk()->assertJsonPath('quota', 10000);
    }

    public function test_open_api_cancel_and_result_download(): void
    {
        Storage::fake('local');
        $tenant = $this->tenant();
        [$client, $secret] = $this->client($tenant);

        // 阻止队列执行，保持任务排队中
        Queue::fake();
        $resp = $this->signedCall($client, $secret, 'POST', 'api/v1/open/v1/tasks', [
            'capability' => 'cutout', 'image_url' => 'uploads/open/test.jpg',
        ])->assertCreated();
        $taskNo = $resp->json('task_no');
        $this->assertSame('queued', Task::where('task_no', $taskNo)->firstOrFail()->status);

        $this->signedCall($client, $secret, 'POST', "api/v1/open/v1/tasks/{$taskNo}/cancel")
            ->assertOk()->assertJsonPath('status', 'cancelled');
        $this->assertSame('cancelled', Task::where('task_no', $taskNo)->firstOrFail()->status);

        // 结果下载链接（供应成品图）
        $batch = Batch::create([
            'batch_no' => 'M7BATCH', 'tenant_id' => $tenant->id, 'store_id' => 0,
            'name' => 'M7 批次', 'capabilities' => ['cutout'], 'status' => 'completed',
        ]);
        Storage::put('results/m7.png', 'fake-png');
        $image = Image::create([
            'tenant_id' => $tenant->id, 'batch_id' => $batch->id,
            'original_path' => 'uploads/open/test.jpg', 'original_name' => 'test.jpg',
            'result_path' => 'results/m7.png', 'status' => 'succeeded',
        ]);

        $download = $this->signedCall($client, $secret, 'GET', "api/v1/open/v1/results/{$image->id}/download")
            ->assertOk()->json();
        $this->assertStringContainsString('signature=', $download['download_url']);
        $this->assertNotEmpty($download['expires_at']);

        // 签名链接可直接下载成品图
        $this->get($download['download_url'])->assertOk();
    }

    public function test_admin_task_monitor_retry_replay_export_and_audit(): void
    {
        $tenant = $this->tenant();
        $admin = $this->admin($tenant);
        Webhook::create([
            'tenant_id' => $tenant->id, 'name' => '任务事件', 'url' => 'https://example.com/task',
            'secret' => 's', 'events' => ['task.succeeded', 'task.failed'], 'status' => 'active',
        ]);
        $failed = Task::create([
            'task_no' => 'M7FAILED001', 'tenant_id' => $tenant->id,
            'capability_code' => 'cutout', 'status' => 'failed',
            'error_message' => '供应商超时', 'params' => [],
            'idempotency_key' => 'm7-idem-1',
        ]);

        $this->actingAs($admin, 'sanctum')
            ->getJson('/api/v1/admin/tasks?status=failed')->assertOk()
            ->assertJsonPath('data.0.task_no', 'M7FAILED001');

        // 手动重试：在原任务上重跑（sync 队列立即成功）
        $this->actingAs($admin, 'sanctum')
            ->postJson("/api/v1/admin/tasks/{$failed->id}/retry", ['image_url' => 'uploads/open/a.jpg'])
            ->assertOk()->assertJsonPath('status', 'queued');
        $this->assertSame('succeeded', $failed->fresh()->status);
        $this->assertSame(1, \App\Models\WebhookDelivery::where('event', 'task.succeeded')->count());

        // 任务重放：创建新任务并记录来源
        $replay = $this->actingAs($admin, 'sanctum')
            ->postJson("/api/v1/admin/tasks/{$failed->id}/replay", ['image_url' => 'uploads/open/a.jpg'])
            ->assertCreated();
        $this->assertSame('M7FAILED001', $replay->json('replayed_from'));
        $this->assertSame('M7FAILED001', Task::where('task_no', $replay->json('task_no'))->firstOrFail()->replayed_from);

        $csv = $this->actingAs($admin, 'sanctum')->get('/api/v1/admin/tasks/export');
        $csv->assertOk();
        $this->assertStringContainsString('text/csv', $csv->headers->get('content-type'));

        AuditLog::create([
            'tenant_id' => $tenant->id, 'user_id' => $admin->id,
            'module' => 'task', 'action' => 'retry',
        ]);
        $logs = $this->actingAs($admin, 'sanctum')
            ->getJson('/api/v1/admin/audit-logs?module=task')->assertOk()->json('data');
        $this->assertContains('retry', collect($logs)->pluck('action')->all());
        $this->assertContains('replay', collect($logs)->pluck('action')->all());
    }

    public function test_usage_capability_dictionary_and_batch_collaboration(): void
    {
        $tenant = $this->tenant();
        $admin = $this->admin($tenant);
        [$client, $secret] = $this->client($tenant);

        // 用量查询
        \App\Models\UsageLog::create([
            'tenant_id' => $tenant->id, 'capability_code' => 'cutout',
            'cost' => 1.5, 'charge' => 3, 'duration_ms' => 1200,
            'success' => true, 'stat_date' => today()->toDateString(),
        ]);
        $this->actingAs($admin, 'sanctum')->getJson('/api/v1/usage/summary?days=7')
            ->assertOk()->assertJsonPath('quota.total', 10000)
            ->assertJsonPath('totals.calls', 1)
            ->assertJsonPath('by_capability.0.capability_code', 'cutout');

        // 能力字典新增后开放平台能力列表立即可见；未被引用的能力可删除
        $this->actingAs($admin, 'sanctum')->postJson('/api/v1/ai/capabilities', [
            'code' => 'm7_capability', 'name' => 'M7 新能力', 'category' => 'test',
        ])->assertCreated()->assertJsonPath('data.code', 'm7_capability');
        $caps = $this->signedCall($client, $secret, 'GET', 'api/v1/open/v1/capabilities')
            ->assertOk()->json('data');
        $this->assertContains('m7_capability', collect($caps)->pluck('code')->all());
        $this->actingAs($admin, 'sanctum')
            ->deleteJson('/api/v1/ai/capabilities/'.\App\Models\AiCapability::where('code', 'm7_capability')->firstOrFail()->id)
            ->assertOk();

        // 批次协作：暂停 / 优先级 / 分配 / 恢复
        $batch = Batch::create([
            'batch_no' => 'M7COLLAB', 'tenant_id' => $tenant->id, 'store_id' => 0,
            'name' => '协作批次', 'capabilities' => ['cutout'], 'status' => 'created',
        ]);
        $retoucher = User::factory()->create(['tenant_id' => $tenant->id, 'status' => 'active']);
        $retoucher->assignRole('retoucher');

        $this->actingAs($admin, 'sanctum')->postJson("/api/v1/batches/{$batch->id}/pause")
            ->assertOk();
        $this->assertNotNull($batch->fresh()->paused_at);
        // 暂停中不得派发
        $this->actingAs($admin, 'sanctum')->postJson("/api/v1/batches/{$batch->id}/start")
            ->assertOk()->assertJsonPath('dispatched', 0);

        $this->actingAs($admin, 'sanctum')->postJson("/api/v1/batches/{$batch->id}/priority", ['priority' => 10])
            ->assertOk()->assertJsonPath('queue', 'retouch_high');
        $this->actingAs($admin, 'sanctum')->postJson("/api/v1/batches/{$batch->id}/assign", [
            'assigned_to' => $retoucher->id, 'note' => '优先处理',
        ])->assertOk()->assertJsonPath('assigned_to', $retoucher->id);
        $this->actingAs($admin, 'sanctum')->postJson("/api/v1/batches/{$batch->id}/resume")
            ->assertOk()->assertJsonPath('paused_at', null);
    }

    public function test_webhook_task_failed_event_on_degrade(): void
    {
        $tenant = $this->tenant();
        Webhook::create([
            'tenant_id' => $tenant->id, 'name' => '失败事件', 'url' => 'https://example.com/fail',
            'secret' => 's', 'events' => ['task.failed'], 'status' => 'active',
        ]);

        // 直接让网关降级，验证 task.failed 事件与失败摘要
        $task = Task::create([
            'task_no' => 'M7DEGRADE', 'tenant_id' => $tenant->id,
            'capability_code' => 'unknown_cap', 'status' => 'queued',
            'idempotency_key' => 'm7-idem-degrade',
        ]);
        app(\App\Services\Ai\AiGateway::class)->degrade($task, '无可用供应商', $tenant->id);

        $this->assertSame(1, \App\Models\WebhookDelivery::where('event', 'task.failed')->count());
    }
}
