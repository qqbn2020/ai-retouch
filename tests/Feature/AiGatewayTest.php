<?php

namespace Tests\Feature;

use App\Enums\CapabilityCode;
use App\Enums\TaskStatus;
use App\Models\AiProvider;
use App\Models\AiProviderCapability;
use App\Models\AiRoutingRule;
use App\Models\Tenant;
use App\Models\UsageLog;
use App\Services\Ai\AiGateway;
use App\Services\CredentialService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AiGatewayTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['ai.gateway.retry_backoff_ms' => 0]);
        \Illuminate\Support\Facades\Cache::flush();
    }

    private function tenant(): Tenant
    {
        return Tenant::create(['name' => '测试影楼', 'code' => 'TEST'.rand(1000, 9999), 'quota' => 1000]);
    }

    private function provider(string $code, array $credentials = [], int $priority = 100): AiProvider
    {
        return AiProvider::create([
            'name' => '供应商'.$code,
            'code' => $code,
            'endpoint' => 'https://'.$code.'.local/api',
            'auth_type' => 'api_key',
            'status' => 'active',
            'priority' => $priority,
            'retry_times' => 1,
            'rate_limit_per_minute' => 600,
            'circuit_breaker_threshold' => 5,
            'credentials_encrypted' => app(CredentialService::class)->encrypt($credentials),
        ]);
    }

    private function mapping(AiProvider $provider, string $capability = 'cutout', string $model = 'mock-v1'): AiProviderCapability
    {
        return AiProviderCapability::create([
            'ai_provider_id' => $provider->id,
            'capability_code' => $capability,
            'model_id' => $model,
            'unit_price' => 0.5,
            'status' => 'active',
        ]);
    }

    private function rule(string $capability, array $candidates, string $strategy = 'priority'): AiRoutingRule
    {
        return AiRoutingRule::create([
            'capability_code' => $capability,
            'strategy' => $strategy,
            'rules' => $candidates,
            'fallback_action' => 'original',
            'enabled' => true,
        ]);
    }

    public function test_gateway_executes_successfully_with_mock_provider(): void
    {
        $tenant = $this->tenant();
        $provider = $this->provider('mock');
        $this->mapping($provider);
        $this->rule('cutout', [['provider_id' => $provider->id, 'model_id' => 'mock-v1']]);

        $task = app(AiGateway::class)->execute('cutout', 'https://example.com/a.jpg', ['strength' => 0.8], [
            'tenant_id' => $tenant->id,
        ]);

        $this->assertSame(TaskStatus::Succeeded->value, $task->status);
        $this->assertStringStartsWith('https://mock.local/', $task->response_summary['result_url']);
        $this->assertSame($provider->id, $task->ai_provider_id);
        $this->assertEquals(0.5, $task->cost);
        $this->assertDatabaseCount('usage_logs', 1);
        $this->assertEquals(0.5, UsageLog::first()->cost);
    }

    public function test_gateway_falls_back_to_second_provider_when_first_fails(): void
    {
        $tenant = $this->tenant();
        // 两个供应商共用 mock 适配器，通过凭证让第一个恒定失败
        $bad = $this->provider('mock', ['always_fail' => true], priority: 1);
        $good = $this->provider('mock_backup', priority: 2);
        // 绑定第二个供应商到 MockAdapter（第一个用默认的 mock 绑定）
        app()->bind('ai.adapter.mock_backup', fn () => app(\App\Services\Ai\MockAdapter::class));

        $this->mapping($bad);
        $this->mapping($good);
        $this->rule('cutout', [
            ['provider_id' => $bad->id, 'model_id' => 'mock-v1', 'priority' => 1],
            ['provider_id' => $good->id, 'model_id' => 'mock-v1', 'priority' => 2],
        ]);

        $task = app(AiGateway::class)->execute('cutout', 'https://example.com/a.jpg', [], [
            'tenant_id' => $tenant->id,
        ]);

        $this->assertSame(TaskStatus::Succeeded->value, $task->status);
        $this->assertSame($good->id, $task->ai_provider_id);
    }

    public function test_gateway_degrades_when_all_providers_fail(): void
    {
        $tenant = $this->tenant();
        $bad = $this->provider('mock', ['always_fail' => true]);
        $this->mapping($bad);
        $this->rule('cutout', [['provider_id' => $bad->id, 'model_id' => 'mock-v1']]);

        $task = app(AiGateway::class)->execute('cutout', 'https://example.com/a.jpg', [], [
            'tenant_id' => $tenant->id,
        ]);

        $this->assertSame(TaskStatus::Failed->value, $task->status);
        $this->assertStringContainsString('失败', $task->error_message);
        $this->assertSame('original', $task->response_summary['fallback_action']);
        $this->assertDatabaseCount('usage_logs', 0);
    }

    public function test_circuit_breaker_opens_after_threshold(): void
    {
        $tenant = $this->tenant();
        $bad = $this->provider('mock', ['always_fail' => true]);
        $bad->update(['circuit_breaker_threshold' => 1, 'retry_times' => 0]);
        $this->mapping($bad);
        $this->rule('cutout', [['provider_id' => $bad->id, 'model_id' => 'mock-v1']]);

        $gateway = app(AiGateway::class);
        $gateway->execute('cutout', 'https://example.com/a.jpg', [], ['tenant_id' => $tenant->id]);

        $breaker = app(\App\Services\Ai\CircuitBreaker::class);
        $this->assertTrue($breaker->isOpen('provider:'.$bad->id));
    }

    public function test_credentials_are_encrypted_and_masked(): void
    {
        $provider = $this->provider('mock', ['api_key' => 'sk-1234567890abcdef']);

        $this->assertStringNotContainsString('sk-1234567890abcdef', $provider->credentials_encrypted);
        $this->assertSame(
            ['api_key' => 'sk-1****cdef'],
            app(CredentialService::class)->masked($provider->fresh())
        );
    }

    public function test_tenant_specific_routing_rule_wins_over_global(): void
    {
        $tenant = $this->tenant();
        $global = $this->provider('mock', priority: 100);
        $specific = $this->provider('specific', priority: 1);
        $this->mapping($global);
        $this->mapping($specific);
        $this->rule('cutout', [['provider_id' => $global->id, 'model_id' => 'mock-v1']]);
        AiRoutingRule::create([
            'tenant_id' => $tenant->id,
            'capability_code' => 'cutout',
            'strategy' => 'priority',
            'rules' => [['provider_id' => $specific->id, 'model_id' => 'mock-v1']],
            'enabled' => true,
        ]);

        $task = app(AiGateway::class)->execute('cutout', 'https://example.com/a.jpg', [], [
            'tenant_id' => $tenant->id,
        ]);

        $this->assertSame($specific->id, $task->ai_provider_id);
    }
}
