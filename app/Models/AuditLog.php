<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AuditLog extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'tenant_id', 'user_id', 'module', 'action', 'target_type',
        'target_id', 'before', 'after', 'ip', 'user_agent', 'created_at',
    ];

    protected function casts(): array
    {
        return [
            'before' => 'array',
            'after' => 'array',
            'created_at' => 'datetime',
        ];
    }

    public static function record(
        string $module,
        string $action,
        ?array $before = null,
        ?array $after = null,
        ?string $targetType = null,
        ?int $targetId = null,
    ): self {
        // 注意：客户 guard 下 auth()->id() 会调用 Customer 未实现的 getAuthIdentifier()，
        // 因此按模型类型安全取值，避免支付回调/客户侧审计写入报错。
        $user = auth()->user();
        $isStaff = $user instanceof \App\Models\User;
        $tenantId = $user instanceof \Illuminate\Database\Eloquent\Model
            ? $user->getAttribute('tenant_id')
            : null;

        return static::create([
            'tenant_id' => $tenantId,
            'user_id' => $isStaff ? $user->id : null,
            'module' => $module,
            'action' => $action,
            'target_type' => $targetType,
            'target_id' => $targetId,
            'before' => $before,
            'after' => $after,
            'ip' => request()->ip(),
            'user_agent' => request()->userAgent(),
            'created_at' => now(),
        ]);
    }
}
