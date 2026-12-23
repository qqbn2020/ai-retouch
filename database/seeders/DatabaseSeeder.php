<?php

namespace Database\Seeders;

use App\Enums\CapabilityCode;
use App\Models\AiCapability;
use App\Models\AiProvider;
use App\Models\AiProviderCapability;
use App\Models\AiRoutingRule;
use App\Models\LabelConfig;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->seedRolesAndPermissions();
        $this->seedCapabilities();
        $this->seedMockProvider();
        $this->seedLabelConfig();
        $this->seedModerationConfig();
        $this->seedAdmin();
    }

    private function seedRolesAndPermissions(): void
    {
        $permissions = [
            'ai.provider.view', 'ai.provider.manage',
            'ai.capability.view', 'ai.capability.manage',
            'ai.routing.manage',
            'tenant.view', 'tenant.manage',
            'store.view', 'store.manage',
            'batch.view', 'batch.create', 'batch.manage',
            'task.view', 'task.retry',
            'order.view', 'order.manage',
            'report.view', 'audit.view',
            'moderation.view', 'moderation.manage',
            'billing.view', 'billing.manage',
            'material.view', 'material.manage',
            'user.view', 'user.manage', 'role.manage',
        ];

        foreach ($permissions as $name) {
            Permission::firstOrCreate(['name' => $name, 'guard_name' => 'web']);
        }

        $superAdmin = Role::firstOrCreate(['name' => 'super_admin', 'guard_name' => 'web']);
        $superAdmin->givePermissionTo(Permission::all());

        $tenantAdmin = Role::firstOrCreate(['name' => 'tenant_admin', 'guard_name' => 'web']);
        $tenantAdmin->givePermissionTo([
            'ai.capability.view', 'ai.routing.manage',
            'store.view', 'store.manage', 'batch.view', 'batch.create',
            'batch.manage', 'task.view', 'task.retry',
            'order.view', 'report.view',
            'moderation.view', 'billing.view', 'material.view',
        ]);

        $retoucher = Role::firstOrCreate(['name' => 'retoucher', 'guard_name' => 'web']);
        $retoucher->givePermissionTo([
            'ai.capability.view', 'batch.view', 'batch.create',
            'task.view', 'task.retry',
        ]);

        Role::firstOrCreate(['name' => 'customer', 'guard_name' => 'web']);
    }

    private function seedCapabilities(): void
    {
        foreach (CapabilityCode::cases() as $index => $case) {
            AiCapability::firstOrCreate(
                ['code' => $case->value],
                [
                    'name' => $case->label(),
                    'category' => $case->category(),
                    'sort_order' => $index,
                    'status' => 'active',
                    'default_params' => [],
                    'param_schema' => [],
                ]
            );
        }
    }

    private function seedMockProvider(): void
    {
        $mock = AiProvider::firstOrCreate(
            ['code' => 'mock'],
            [
                'name' => 'Mock 联调供应商',
                'description' => '用于开发联调的模拟供应商，不产生真实调用',
                'endpoint' => 'https://mock.local/api',
                'auth_type' => 'api_key',
                'env' => 'sandbox',
                'status' => 'active',
                'priority' => 100,
                'retry_times' => 1,
                'rate_limit_per_minute' => 600,
                'circuit_breaker_threshold' => 5,
            ]
        );

        foreach (CapabilityCode::cases() as $case) {
            AiProviderCapability::firstOrCreate(
                [
                    'ai_provider_id' => $mock->id,
                    'capability_code' => $case->value,
                    'model_id' => 'mock-v1',
                ],
                [
                    'model_name' => 'Mock '.$case->label(),
                    'unit_price' => 0.01,
                    'status' => 'active',
                    'quality_score' => 5,
                ]
            );

            AiRoutingRule::firstOrCreate(
                [
                    'capability_code' => $case->value,
                    'tenant_id' => null,
                    'store_id' => null,
                    'scene' => null,
                ],
                [
                    'strategy' => 'priority',
                    'rules' => [
                        ['provider_id' => $mock->id, 'model_id' => 'mock-v1', 'weight' => 100, 'priority' => 1],
                    ],
                    'fallback_action' => 'original',
                    'enabled' => true,
                    'sort_order' => 0,
                ]
            );
        }
    }

    private function seedLabelConfig(): void
    {
        LabelConfig::firstOrCreate(
            ['tenant_id' => null],
            [
                'explicit_enabled' => true,
                'explicit_text' => 'AI生成合成',
                'explicit_position' => 'bottom_right',
                'explicit_font_size' => 24,
                'explicit_color' => '#FFFFFF',
                'implicit_enabled' => true,
                'implicit_fields' => [
                    'attribute' => 'AI生成合成',
                    'provider_code_field' => 'AIGCProvider',
                    'content_id_field' => 'AIGCContentId',
                ],
            ]
        );
    }

    private function seedModerationConfig(): void
    {
        \App\Models\ModerationConfig::firstOrCreate(
            ['tenant_id' => null],
            [
                'enabled' => true,
                'mode' => 'local',
                'auth_type' => 'api_key',
                'request_template' => ['image_url' => '{{image_url}}', 'scene' => '{{scene}}'],
                'response_mapping' => [
                    'decision_path' => 'data.decision',
                    'score_path' => 'data.score',
                    'labels_path' => 'data.labels',
                    'threshold' => 0.8,
                ],
                'rules' => [
                    'blocked_keywords' => [],
                    'review_keywords' => [],
                    'allowed_mimes' => ['image/jpeg', 'image/png', 'image/webp', 'image/bmp'],
                    'max_size_mb' => 50,
                ],
                'reject_action' => 'block',
                'failure_action' => 'review',
            ]
        );
    }

    private function seedAdmin(): void
    {
        $admin = User::firstOrCreate(
            ['email' => 'admin@example.com'],
            [
                'name' => '平台管理员',
                'password' => Hash::make('admin123456'),
                'status' => 'active',
            ]
        );
        $admin->assignRole('super_admin');
    }
}
