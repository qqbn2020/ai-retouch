<?php

namespace Tests\Feature;

use App\Models\ApiClient;
use App\Models\Tenant;
use App\Models\Webhook;
use App\Services\CredentialService;
use App\Services\WebhookDispatcher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class M4OpenApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['payment.sandbox' => true, 'ai.gateway.retry_backoff_ms' => 0]);
        \Illuminate\Support\Facades\Cache::flush();
    }

    private function tenant(): Tenant
    {
        return Tenant::firstOrCreate(['code' => 'OPENAPI'], ['name' => '开放平台测试', 'quota' => 10000]);
    }

    private function client(Tenant $tenant, array $scopes = ['*']): array
    {
        $secret = 'secret_test_key_123456';
        $client = ApiClient::create([
            'tenant_id' => $tenant->id,
            'name' => '第三方平台',
            'app_key' => 'ak_test_'.uniqid(),
            'app_secret_encrypted' => app(CredentialService::class)->encryptString($secret),
            'scopes' => $scopes,
            'status' => 'active',
        ]);

        return [$client, $secret];
    }

    private function signedHeaders(ApiClient $client, string $secret, string $method, string $path, string $body = ''): array
    {
        $timestamp = (string) time();
        $nonce = bin2hex(random_bytes(8));
        $bodyHash = hash('sha256', $body);
        $canonical = implode("\n", [$method, $path, $timestamp, $nonce, $bodyHash]);
        $signature = hash_hmac('sha256', $canonical, $secret);

        // $this->call() 的 server 参数需要 HTTP_ 前缀才能作为请求头
        return [
            'HTTP_X_AIGC_KEY' => $client->app_key,
            'HTTP_X_AIGC_TIMESTAMP' => $timestamp,
            'HTTP_X_AIGC_NONCE' => $nonce,
            'HTTP_X_AIGC_SIGNATURE' => $signature,
            'CONTENT_TYPE' => 'application/json',
        ];
    }

    public function test_signed_request_can_create_batch_and_query(): void
    {
        $tenant = $this->tenant();
        [$client, $secret] = $this->client($tenant);

        // 需要 seeder 提供能力路由，直接建 mock 供应商链路
        $this->seed();

        $body = json_encode([
            'name' => '第三方批次',
            'capabilities' => ['cutout'],
            'images' => [
                ['original_path' => 'uploads/x.jpg', 'original_name' => 'x.jpg'],
            ],
        ]);
        $path = 'api/v1/open/v1/batches';
        $headers = $this->signedHeaders($client, $secret, 'POST', $path, $body);

        $resp = $this->call('POST', '/'.$path, [], [], [], $headers, $body);
        $resp->assertCreated()->assertJsonPath('status', 'created');
        $batchNo = $resp->json('batch_no');
        $this->assertNotEmpty($batchNo);

        // 用签名查询批次
        $queryPath = "api/v1/open/v1/batches/{$batchNo}";
        $queryHeaders = $this->signedHeaders($client, $secret, 'GET', $queryPath);
        $this->call('GET', '/'.$queryPath, [], [], [], $queryHeaders)
            ->assertOk()
            ->assertJsonPath('batch_no', $batchNo)
            ->assertJsonPath('total_images', 1);
    }

    public function test_invalid_signature_is_rejected(): void
    {
        $tenant = $this->tenant();
        [$client, $secret] = $this->client($tenant);

        $body = json_encode(['name' => 'x', 'capabilities' => ['cutout']]);
        $headers = $this->signedHeaders($client, $secret, 'POST', 'api/v1/open/v1/batches', $body);
        $headers['HTTP_X_AIGC_SIGNATURE'] = 'bad_signature';

        $this->call('POST', '/api/v1/open/v1/batches', [], [], [], $headers, $body)
            ->assertUnauthorized()->assertJsonPath('message', '签名校验失败');
    }

    public function test_scope_enforcement_and_replay_protection(): void
    {
        $tenant = $this->tenant();
        [$client, $secret] = $this->client($tenant, ['task.read']); // 无 task.create 权限

        $body = json_encode(['name' => 'x', 'capabilities' => ['cutout']]);
        $path = 'api/v1/open/v1/batches';
        $headers = $this->signedHeaders($client, $secret, 'POST', $path, $body);

        $this->call('POST', '/'.$path, [], [], [], $headers, $body)
            ->assertForbidden()->assertJsonPath('message', '该客户端无权限访问：task.create');

        // 重放攻击：同一 nonce 再次请求（用有权限的客户端）
        [$client2, $secret2] = $this->client($tenant, ['*']);
        $headers2 = $this->signedHeaders($client2, $secret2, 'GET', 'api/v1/open/v1/capabilities');
        $this->call('GET', '/api/v1/open/v1/capabilities', [], [], [], $headers2)->assertOk();
        $this->call('GET', '/api/v1/open/v1/capabilities', [], [], [], $headers2)
            ->assertUnauthorized()->assertJsonPath('message', '重复请求（nonce 已使用）');
    }

    public function test_webhook_dispatch_signs_request_and_records_delivery(): void
    {
        Http::fake(['*' => Http::response('ok', 200)]);

        $tenant = $this->tenant();
        $webhook = Webhook::create([
            'tenant_id' => $tenant->id,
            'name' => '回调测试',
            'url' => 'https://example.com/hook',
            'secret' => 'webhook_secret',
            'events' => ['batch.completed'],
            'status' => 'active',
        ]);

        $count = app(WebhookDispatcher::class)->dispatch('batch.completed', [
            'batch_no' => 'BTEST', 'status' => 'completed',
        ], $tenant->id);

        $this->assertSame(1, $count);
        $delivery = $webhook->deliveries()->first();
        $this->assertSame('success', $delivery->status);
        $this->assertSame(200, $delivery->response_code);

        Http::assertSent(function ($request) {
            return $request->hasHeader('X-AIGC-Signature')
                && $request->hasHeader('X-AIGC-Event', 'batch.completed')
                && $request->hasHeader('X-AIGC-Delivery');
        });
    }
}
