<?php

namespace Database\Seeders;

use App\Enums\CapabilityCode;
use App\Models\AiCapability;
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
        $this->seedLabelConfig();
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
