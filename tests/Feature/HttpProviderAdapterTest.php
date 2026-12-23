<?php

namespace Tests\Feature;

use App\Models\AiProvider;
use App\Models\AiProviderCapability;
use App\Models\AiRoutingRule;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Ai\AdapterFactory;
use App\Services\Ai\AiGateway;
use App\Services\Ai\HttpProviderAdapter;
use App\Services\CredentialService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class HttpProviderAdapterTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(\Database\Seeders\DatabaseSeeder::class);
        Cache::flush();
    }

    private function provider(array $config, string $endpoint = 'https://vendor.test/api'): AiProvider
    {
        return AiProvider::create([
            'name' => '真实供应商', 'code' => 'real_vendor_'.rand(1000, 9999),
            'endpoint' => $endpoint, 'auth_type' => 'api_key', 'status' => 'active',
            'priority' => 1, 'retry_times' => 0, 'rate_limit_per_minute' => 600,
            'concurrency_limit' => 0, 'circuit_breaker_threshold' => 5,
            'credentials_encrypted' => app(CredentialService::class)->encrypt(['api_key' => 'sk-real-123456']),
            'protocol_config' => $config,
        ]);
    }

    private function syncConfig(): array
    {
        return [
            'mode' => 'sync',
            'auth' => ['type' => 'api_key', 'header' => 'X-Vendor-Key'],
            'headers' => ['X-Client' => 'ai-retouch'],
            'submit' => [
                'method' => 'POST', 'path' => '/v1/retouch',
                'body' => ['image_url' => '{{image_url}}', 'capability' => '{{capability}}', 'params' => '{{params}}'],
                'task_id_path' => 'data.id',
                'status_path' => 'data.status',
                'result_url_path' => 'data.output_url',
            ],
            'status_map' => ['OK' => 'succeeded'],
            'health' => ['method' => 'GET', 'path' => '/v1/health'],
        ];
    }

    private function asyncConfig(): array
    {
        return [
            'mode' => 'async',
            'auth' => ['type' => 'bearer'],
            'submit' => [
                'method' => 'POST', 'path' => '/v1/tasks',
                'body' => ['image' => '{{image_url}}', 'model' => '{{model_id}}'],
                'task_id_path' => 'data.task_id',
                'status_path' => 'data.status',
            ],
            'query' => [
                'method' => 'GET', 'path' => '/v1/tasks/{{task_id}}',
                'status_path' => 'data.status',
                'result_url_path' => 'data.result_url',
                'error_path' => 'data.message',
            ],
            'status_map' => ['QUEUED' => 'processing', 'RUNNING' => 'processing', 'DONE' => 'succeeded'],
            'health' => ['method' => 'GET', 'path' => '/v1/health'],
        ];
    }

    public function test_sync_provider_returns_result_without_extra_query_request(): void
    {
        Http::fake(['vendor.test/*' => Http::response([
            'data' => ['id' => 'job_001', 'status' => 'OK', 'output_url' => 'https://cdn.vendor.test/out.png'],
        ], 200)]);

        $adapter = app(AdapterFactory::class)->make($this->provider($this->syncConfig()));
        $this->assertInstanceOf(HttpProviderAdapter::class, $adapter);

        $submitted = $adapter->submit('cutout', 'https://oss.test/a.jpg', ['strength' => 0.8], 'IDEM-001');
        $this->assertSame('job_001', $submitted['task_id']);

        $result = $adapter->query('job_001');
        $this->assertSame('succeeded', $result['status']);
        $this->assertSame('https://cdn.vendor.test/out.png', $result['result_url']);

        // 网关 submit 后紧随的 query 命中实例缓存，全程只有 1 次外部请求
        Http::assertSentCount(1);
        Http::assertSent(function ($request) {
            return $request->hasHeader('X-Vendor-Key', 'sk-real-123456')
                && $request->hasHeader('Idempotency-Key', 'IDEM-001')
                && $request->hasHeader('X-Client', 'ai-retouch')
                && $request['image_url'] === 'https://oss.test/a.jpg'
                && $request['capability'] === 'cutout'
                && $request['params'] === ['strength' => 0.8];
        });
    }

    public function test_async_provider_maps_status_and_result_url(): void
    {
        Http::fake(['vendor.test/*' => Http::sequence()
            ->push(['data' => ['task_id' => 'task_777', 'status' => 'QUEUED']], 200)
            ->push(['data' => ['status' => 'RUNNING']], 200)
            ->push(['data' => ['status' => 'DONE', 'result_url' => 'https://cdn.vendor.test/r.png']], 200),
        ]);

        $adapter = app(AdapterFactory::class)->make($this->provider($this->asyncConfig()));
        $submitted = $adapter->submit('beauty', 'https://oss.test/b.jpg', ['model_id' => 'beauty-v2'], 'IDEM-002');
        $this->assertSame('processing', $submitted['status']);
        $this->assertSame('task_777', $submitted['task_id']);

        $this->assertSame('processing', $adapter->query('task_777')['status']);
        $final = $adapter->query('task_777');
        $this->assertSame('succeeded', $final['status']);
        $this->assertSame('https://cdn.vendor.test/r.png', $final['result_url']);

        Http::assertSentCount(3);
        Http::assertSent(fn ($r) => $r->hasHeader('Authorization', 'Bearer sk-real-123456'));
        Http::assertSent(fn ($r) => str_contains($r->url(), '/v1/tasks/task_777'));
        Http::assertSent(fn ($r) => $r->method() === 'POST' && ($r['model'] ?? null) === 'beauty-v2');
    }

    public function test_gateway_full_chain_works_with_configured_real_provider(): void
    {
        Http::fake(['vendor.test/*' => Http::response([
            'data' => ['id' => 'job_gateway', 'status' => 'OK', 'output_url' => 'https://mock.local/results/real.png'],
        ], 200)]);

        AiRoutingRule::where('capability_code', 'cutout')->delete();
        AiProvider::where('code', 'mock')->update(['status' => 'disabled']);

        $tenant = Tenant::create(['name' => '真实供应商测试', 'code' => 'REAL'.rand(1000, 9999), 'quota' => 100]);
        $provider = $this->provider($this->syncConfig());
        AiProviderCapability::create([
            'ai_provider_id' => $provider->id, 'capability_code' => 'cutout',
            'model_id' => 'real-v1', 'unit_price' => 0.12, 'status' => 'active',
        ]);
        AiRoutingRule::create([
            'capability_code' => 'cutout', 'strategy' => 'priority',
            'rules' => [['provider_id' => $provider->id, 'model_id' => 'real-v1', 'priority' => 1]],
            'enabled' => true,
        ]);

        $task = app(AiGateway::class)->execute('cutout', 'https://oss.test/g.jpg', [], [
            'tenant_id' => $tenant->id,
        ]);

        $this->assertSame('succeeded', $task->status);
        $this->assertSame($provider->id, (int) $task->ai_provider_id);
        $this->assertSame('https://mock.local/results/real.png', $task->response_summary['result_url']);
        $this->assertEquals(0.12, (float) $task->cost);
        Http::assertSentCount(1);
    }

    public function test_health_check_and_protocol_template_api(): void
    {
        Http::fake(['vendor.test/*' => Http::response(['ok' => true], 200)]);
        $adapter = app(AdapterFactory::class)->make($this->provider($this->syncConfig()));
        $this->assertTrue($adapter->healthCheck());

        $admin = User::factory()->create(['status' => 'active']);
        $admin->assignRole('super_admin');

        $this->actingAs($admin, 'sanctum')
            ->getJson('/api/v1/ai/protocol-template')
            ->assertOk()->assertJsonPath('data.mode', 'async')
            ->assertJsonStructure(['data' => ['submit', 'query', 'status_map', 'health']]);

        $providers = $this->actingAs($admin, 'sanctum')
            ->getJson('/api/v1/ai/providers')->assertOk()->json('data');
        $target = collect($providers)->firstWhere('code', 'real_vendor_'.''); // 列表包含全部供应商
        $this->assertNotEmpty($providers);
        $this->assertTrue(collect($providers)->contains(fn ($p) => ! empty($p['protocol_config'])));
    }

    public function test_provider_api_can_save_protocol_config(): void
    {
        $admin = User::factory()->create(['status' => 'active']);
        $admin->assignRole('super_admin');

        $created = $this->actingAs($admin, 'sanctum')
            ->postJson('/api/v1/ai/providers', [
                'name' => '配置化供应商', 'code' => 'cfg_vendor',
                'endpoint' => 'https://vendor.test/api', 'auth_type' => 'api_key',
                'credentials' => ['api_key' => 'sk-cfg'],
                'protocol_config' => $this->asyncConfig(),
            ])->assertCreated()->json('data');

        $this->assertSame('async', $created['protocol_config']['mode']);
        $this->assertArrayNotHasKey('credentials_encrypted', $created);

        $this->actingAs($admin, 'sanctum')
            ->putJson('/api/v1/ai/providers/'.$created['id'], [
                'protocol_config' => array_merge($this->asyncConfig(), ['mode' => 'sync']),
            ])->assertOk()->assertJsonPath('data.protocol_config.mode', 'sync');
    }

    public function test_failed_query_status_raises_instead_of_being_recorded_as_success(): void
    {
        Http::fake(['vendor.test/*' => Http::sequence()
            ->push(['data' => ['task_id' => 'task_fail', 'status' => 'QUEUED']], 200)
            ->push(['data' => ['status' => 'FAILED', 'message' => '图片不合规']], 200),
        ]);

        $config = $this->asyncConfig();
        $config['status_map']['FAILED'] = 'failed';
        $adapter = app(AdapterFactory::class)->make($this->provider($config));
        $submitted = $adapter->submit('cutout', 'https://oss.test/a.jpg', [], 'IDEM-FAIL');

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('图片不合规');
        $adapter->query($submitted['task_id']);
    }

    public function test_http_error_is_reported_as_runtime_exception(): void
    {
        Http::fake(['vendor.test/*' => Http::response(['data' => ['message' => '配额不足']], 429)]);
        $adapter = app(AdapterFactory::class)->make($this->provider($this->syncConfig()));

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('配额不足');
        $adapter->submit('cutout', 'https://oss.test/a.jpg', [], 'IDEM-ERR');
    }
}
