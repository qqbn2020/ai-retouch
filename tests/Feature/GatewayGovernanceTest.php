<?php

namespace Tests\Feature;

use App\Contracts\AiProviderAdapter;
use App\Jobs\PollAiTask;
use App\Models\AiProvider;
use App\Models\AiProviderCapability;
use App\Models\AiRoutingRule;
use App\Models\Notification;
use App\Models\Tenant;
use App\Services\Ai\AiGateway;
use App\Services\Ai\AiProviderConcurrency;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class GatewayGovernanceTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenant;
    private AiProvider $provider;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(\DatabaseSeeder::class);

        $this->tenant = Tenant::create([
            'name' => '治理测试影楼', 'code' => 'GOV'.rand(1000, 9999), 'quota' => 1000,
        ]);

        // 隔离 seeder 的默认 Mock 路由
        AiRoutingRule::where('capability_code', 'cutout')->delete();
        AiProvider::where('code', 'mock')->update(['status' => 'disabled']);

        $this->provider = AiProvider::create([
            'name' => '异步供应商', 'code' => 'async_mock', 'endpoint' => 'https://async.local',
            'auth_type' => 'api_key', 'status' => 'active', 'priority' => 1,
            'retry_times' => 0, 'rate_limit_per_minute' => 600,
            'concurrency_limit' => 0, 'circuit_breaker_threshold' => 5,
        ]);

        AiProviderCapability::create([
            'ai_provider_id' => $this->provider->id, 'capability_code' => 'cutout',
            'model_id' => 'async-v1', 'unit_price' => 0.05, 'status' => 'active',
        ]);

        AiRoutingRule::create([
            'capability_code' => 'cutout', 'strategy' => 'priority',
            'rules' => [['provider_id' => $this->provider->id, 'model_id' => 'async-v1', 'priority' => 1]],
            'enabled' => true,
        ]);
    }

    private function bindAdapter(bool $querySucceeds): void
    {
        $adapter = new class($querySucceeds) implements AiProviderAdapter
        {
            public function __construct(private readonly bool $querySucceeds) {}

            public function submit(string $capability, string $imageUrl, array $params, string $idempotencyKey): array
            {
                return ['task_id' => 'async_task_1', 'status' => 'processing', 'raw' => []];
            }

            public function query(string $providerTaskId): array
            {
                return $this->querySucceeds
                    ? ['status' => 'succeeded', 'result_url' => 'https://mock.local/results/async.png', 'error' => null, 'raw' => []]
                    : ['status' => 'processing', 'result_url' => null, 'error' => null, 'raw' => []];
            }

            public function healthCheck(): bool
            {
                return true;
            }
        };

        $this->app->bind('ai.adapter.async_mock', fn () => $adapter);
    }

    public function test_processing_result_dispatches_poll_job_and_finalizes(): void
    {
        $this->bindAdapter(true);

        $task = app(AiGateway::class)->execute('cutout', 'https://mock.local/a.jpg', [], [
            'tenant_id' => $this->tenant->id,
        ]);

        $this->assertSame('succeeded', $task->status);
        $this->assertSame('https://mock.local/results/async.png', $task->response_summary['result_url']);
        $this->assertSame(1, (int) $this->tenant->fresh()->used_quota, '成功任务应扣减 1 张额度');
    }

    public function test_poll_job_requeues_while_still_processing(): void
    {
        $this->bindAdapter(false);
        Queue::fake();

        $task = app(AiGateway::class)->execute('cutout', 'https://mock.local/a.jpg', [], [
            'tenant_id' => $this->tenant->id,
        ]);

        $this->assertSame('processing', $task->status);
        Queue::assertPushed(PollAiTask::class, 1);
        $this->assertSame(0, (int) $this->tenant->fresh()->used_quota, '未成功不应扣减额度');
    }

    public function test_provider_concurrency_limit_blocks_excess_calls(): void
    {
        $this->bindAdapter(true);
        $gate = app(AiProviderConcurrency::class);
        $this->provider->update(['concurrency_limit' => 1]);
        $this->assertTrue($gate->acquire($this->provider->fresh()));

        $task = app(AiGateway::class)->execute('cutout', 'https://mock.local/a.jpg', [], [
            'tenant_id' => $this->tenant->id,
        ]);

        $this->assertSame('failed', $task->status);
        $this->assertStringContainsString('并发已满', $task->error_message);

        $gate->release($this->provider->fresh());
        $task2 = app(AiGateway::class)->execute('cutout', 'https://mock.local/a.jpg', [], [
            'tenant_id' => $this->tenant->id,
        ]);
        $this->assertSame('succeeded', $task2->status);
        $this->assertSame(0, $gate->active($this->provider->fresh()));
    }

    public function test_quota_exhaustion_degrades_and_low_quota_warns(): void
    {
        $this->bindAdapter(true);
        $this->tenant->update(['quota' => 3, 'used_quota' => 2]);

        $task = app(AiGateway::class)->execute('cutout', 'https://mock.local/a.jpg', [], [
            'tenant_id' => $this->tenant->id,
        ]);
        $this->assertSame('succeeded', $task->status);
        $this->assertSame(3, (int) $this->tenant->fresh()->used_quota);
        $this->assertDatabaseHas('notifications', [
            'tenant_id' => $this->tenant->id, 'type' => 'quota_low',
        ]);

        $blocked = app(AiGateway::class)->execute('cutout', 'https://mock.local/a.jpg', [], [
            'tenant_id' => $this->tenant->id,
        ]);
        $this->assertSame('failed', $blocked->status);
        $this->assertStringContainsString('额度已用尽', $blocked->error_message);
        $this->assertSame(3, (int) $this->tenant->fresh()->used_quota);
    }
}
