<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ApiSmokeTest extends TestCase
{
    use RefreshDatabase;

    public function test_health_endpoint_returns_ok(): void
    {
        $this->getJson('/api/v1/health')
            ->assertOk()
            ->assertJsonPath('status', 'ok');
    }

    public function test_login_returns_token_and_user_info(): void
    {
        $user = User::factory()->create([
            'email' => 'retoucher@example.com',
            'password' => bcrypt('secret123456'),
            'status' => 'active',
        ]);

        $response = $this->postJson('/api/v1/auth/login', [
            'account' => 'retoucher@example.com',
            'password' => 'secret123456',
        ]);

        $response->assertOk()
            ->assertJsonStructure(['token', 'token_type', 'user' => ['id', 'name', 'roles']]);

        $this->assertNotEmpty($response->json('token'));
    }

    public function test_login_rejects_wrong_password(): void
    {
        User::factory()->create([
            'email' => 'retoucher@example.com',
            'password' => bcrypt('secret123456'),
            'status' => 'active',
        ]);

        $this->postJson('/api/v1/auth/login', [
            'account' => 'retoucher@example.com',
            'password' => 'wrong-password',
        ])->assertUnprocessable()->assertJsonValidationErrors('account');
    }

    public function test_capabilities_require_auth(): void
    {
        $this->getJson('/api/v1/capabilities')->assertUnauthorized();
    }
}
