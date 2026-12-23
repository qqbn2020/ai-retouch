<?php

namespace Tests\Feature;

use App\Models\ContentAudit;
use App\Models\Customer;
use App\Models\ModerationConfig;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ContentModerationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(\Database\Seeders\DatabaseSeeder::class);
        Cache::flush();
        Storage::fake('local');
    }

    private function admin(): User
    {
        $user = User::factory()->create(['status' => 'active']);
        $user->assignRole('super_admin');

        return $user;
    }

    private function tenant(): Tenant
    {
        return Tenant::create(['name' => '审核测试', 'code' => 'MOD'.rand(1000, 9999), 'quota' => 100]);
    }

    private function token(Customer $customer): string
    {
        return $customer->createToken('test')->plainTextToken;
    }

    public function test_local_blocked_keyword_is_rejected_and_recorded(): void
    {
        ModerationConfig::whereNull('tenant_id')->update([
            'rules' => [
                'blocked_keywords' => ['forbidden'],
                'review_keywords' => [],
                'allowed_mimes' => ['image/jpeg', 'image/png'],
                'max_size_mb' => 50,
            ],
        ]);

        $result = app(\App\Services\Compliance\ContentModerationService::class)->check(
            'uploads/forbidden_photo.jpg',
            ['tenant_id' => null, 'source' => 'manual']
        );

        $this->assertSame('reject', $result['decision']);
        $this->assertContains('keyword:forbidden', $result['labels']);
        $this->assertSame('pending_handled', ContentAudit::findOrFail($result['audit_id'])->status);
    }

    public function test_review_keyword_marks_pending_then_manual_handle_resolves_it(): void
    {
        $admin = $this->admin();
        ModerationConfig::whereNull('tenant_id')->update([
            'rules' => ['blocked_keywords' => [], 'review_keywords' => ['suspect'], 'allowed_mimes' => [], 'max_size_mb' => 0],
        ]);

        $result = app(\App\Services\Compliance\ContentModerationService::class)->check(
            'uploads/suspect_scene.jpg',
            ['tenant_id' => null, 'source' => 'manual']
        );
        $this->assertSame('review', $result['decision']);

        $this->actingAs($admin, 'sanctum')
            ->postJson("/api/v1/admin/moderation/records/{$result['audit_id']}/handle", [
                'action' => 'approve', 'note' => '人工确认无误',
            ])->assertOk()->assertJsonPath('data.decision', 'pass');

        $audit = ContentAudit::findOrFail($result['audit_id']);
        $this->assertSame('done', $audit->status);
        $this->assertSame('人工确认无误', $audit->handle_note);
    }

    public function test_third_party_mode_maps_response_and_falls_back_on_failure(): void
    {
        $config = ModerationConfig::whereNull('tenant_id')->firstOrFail();
        $config->update([
            'mode' => 'third_party',
            'provider' => 'vendor_moderation',
            'endpoint' => 'https://moderation.vendor.test/v1/check',
            'auth_type' => 'api_key',
            'response_mapping' => [
                'decision_path' => 'data.decision',
                'score_path' => 'data.score',
                'labels_path' => 'data.labels',
                'threshold' => 0.8,
            ],
        ]);

        Http::fake([
            'moderation.vendor.test/*' => Http::sequence()
                ->push(['data' => ['decision' => 'block', 'score' => 0.97, 'labels' => ['violence']]])
                ->pushStatus(503),
        ]);

        $service = app(\App\Services\Compliance\ContentModerationService::class);
        $first = $service->check('uploads/a.jpg', ['tenant_id' => null, 'source' => 'manual']);
        $this->assertSame('reject', $first['decision']);
        $this->assertContains('violence', $first['labels']);

        // 第三方不可用时按 failure_action=review 兜底
        $second = $service->check('uploads/b.jpg', ['tenant_id' => null, 'source' => 'manual']);
        $this->assertSame('review', $second['decision']);
        $this->assertContains('provider_unavailable', $second['labels']);
    }

    public function test_config_api_encrypts_secret_and_config_is_effective(): void
    {
        $admin = $this->admin();
        $tenant = $this->tenant();
        $global = ModerationConfig::whereNull('tenant_id')->firstOrFail();

        $created = $this->actingAs($admin, 'sanctum')
            ->postJson('/api/v1/admin/moderation/configs', [
                'tenant_id' => $tenant->id,
                'mode' => 'third_party',
                'provider' => 'ali_audit',
                'endpoint' => 'https://audit.example.com/check',
                'credentials' => 'sk-audit-secret-123456',
            ])->assertCreated()->json('data');

        $stored = ModerationConfig::findOrFail($created['id']);
        $this->assertStringNotContainsString('sk-audit-secret-123456', $stored->credentials_encrypted);
        $this->assertStringNotContainsString('sk-audit-secret-123456', json_encode($created));
        $this->assertSame('sk-audit-secret-123456', app(\App\Services\CredentialService::class)->decryptString($stored->credentials_encrypted));

        $this->actingAs($admin, 'sanctum')
            ->putJson("/api/v1/admin/moderation/configs/{$global->id}", ['enabled' => false])
            ->assertOk()->assertJsonPath('data.enabled', false);
    }

    public function test_customer_upload_is_blocked_when_rule_hits(): void
    {
        ModerationConfig::whereNull('tenant_id')->update([
            'rules' => [
                'blocked_keywords' => ['blocked'],
                'review_keywords' => [],
                'allowed_mimes' => ['image/jpeg'],
                'max_size_mb' => 50,
            ],
        ]);

        $customer = Customer::create([
            'tenant_id' => $this->tenant()->id,
            'name' => '审核客户',
            'phone' => '13900139001',
            'status' => 'active',
        ]);
        $token = $this->token($customer);

        $dir = storage_path('app/tmp');
        @mkdir($dir, 0755, true);
        $tmp = $dir.'/moderation_test_'.uniqid().'.jpg';
        file_put_contents($tmp, "\xFF\xD8\xFF\xE0".str_repeat('A', 512));

        try {
            $resp = $this->withToken($token)->post('/api/v1/customer/uploads', [
                'file' => new UploadedFile($tmp, 'blocked_photo.jpg', 'image/jpeg', null, true),
            ]);
        } finally {
            @unlink($tmp);
        }

        $resp->assertStatus(422)->assertJsonPath('message', '图片未通过内容审核，已拦截');
        $this->assertCount(0, Storage::disk('local')->allFiles('customer-uploads'));
        $this->assertSame(1, ContentAudit::where('source', 'customer_upload')->where('decision', 'reject')->count());
    }

    public function test_stats_and_records_are_exposed(): void
    {
        $admin = $this->admin();
        app(\App\Services\Compliance\ContentModerationService::class)->check('uploads/ok.jpg', ['tenant_id' => null, 'source' => 'manual']);

        $this->actingAs($admin, 'sanctum')
            ->getJson('/api/v1/admin/moderation/records')->assertOk()->assertJsonStructure(['data']);
        $this->actingAs($admin, 'sanctum')
            ->getJson('/api/v1/admin/moderation/stats')->assertOk()->assertJsonPath('data.total', 1);
    }
}
