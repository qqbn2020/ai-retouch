<?php

namespace Tests\Feature;

use App\Models\AiProvider;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AiConfigApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(\Database\Seeders\DatabaseSeeder::class);
        \Illuminate\Support\Facades\Cache::flush();
    }

    private function adminWithRoles(array $roles): User
    {
        $user = User::factory()->create(['status' => 'active']);
        foreach ($roles as $role) {
            $user->assignRole($role);
        }

        return $user;
    }

    public function test_provider_crud_encrypts_credentials_and_hides_them(): void
    {
        $admin = $this->adminWithRoles(['super_admin']);

        $created = $this->actingAs($admin, 'sanctum')->postJson('/api/v1/ai/providers', [
            'name' => '真实供应商',
            'code' => 'real_vendor',
            'endpoint' => 'https://api.vendor.com/v1',
            'auth_type' => 'api_key',
            'credentials' => ['api_key' => 'sk-secret-1234567890'],
        ])->assertCreated()->json('data');

        $provider = AiProvider::find($created['id']);
        $this->assertStringNotContainsString('sk-secret-1234567890', $provider->credentials_encrypted);

        $list = $this->actingAs($admin, 'sanctum')->getJson('/api/v1/ai/providers')
            ->assertOk()->json('data');

        $this->assertStringNotContainsString('sk-secret-1234567890', json_encode($list));
        $this->assertSame('sk-s****7890', collect($list)->firstWhere('code', 'real_vendor')['credentials']['api_key']);
    }

    public function test_health_check_endpoint_uses_adapter(): void
    {
        $admin = $this->adminWithRoles(['super_admin']);
        $provider = AiProvider::where('code', 'mock')->firstOrFail();

        $this->actingAs($admin, 'sanctum')
            ->postJson("/api/v1/ai/providers/{$provider->id}/health-check")
            ->assertOk()
            ->assertJsonPath('healthy', true);

        $this->assertSame('healthy', $provider->fresh()->health_status);
    }

    public function test_user_without_permission_cannot_manage_providers(): void
    {
        $user = $this->adminWithRoles(['retoucher']);

        $this->actingAs($user, 'sanctum')
            ->getJson('/api/v1/ai/providers')
            ->assertForbidden();
    }

    public function test_routing_rule_can_be_created_and_listed(): void
    {
        $admin = $this->adminWithRoles(['super_admin']);
        $provider = AiProvider::where('code', 'mock')->firstOrFail();

        $this->actingAs($admin, 'sanctum')->postJson('/api/v1/ai/routing-rules', [
            'capability_code' => 'cutout',
            'strategy' => 'priority',
            'rules' => [['provider_id' => $provider->id, 'model_id' => 'mock-v1', 'priority' => 1]],
            'fallback_action' => 'original',
        ])->assertCreated();

        $rules = $this->actingAs($admin, 'sanctum')->getJson('/api/v1/ai/routing-rules?capability=cutout')
            ->assertOk()->json('data');

        $this->assertCount(2, $rules); // seeder 默认规则 + 新建规则
        $this->assertTrue(collect($rules)->contains(fn ($r) => $r['rules'][0]['priority'] === 1));
    }

    public function test_gateway_api_returns_result_for_authenticated_user(): void
    {
        $user = $this->adminWithRoles(['retoucher']);

        $response = $this->actingAs($user, 'sanctum')->postJson('/api/v1/gateway/retouch', [
            'capability' => 'cutout',
            'image_url' => 'https://example.com/photo.jpg',
        ])->assertOk();

        $response->assertJsonPath('status', 'succeeded');
        $this->assertNotNull($response->json('result_url'));
    }
}
