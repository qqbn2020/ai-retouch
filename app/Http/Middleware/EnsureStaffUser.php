<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * 员工接口兜底：确保通过 auth:sanctum 认证的是员工 User，而非客户 Customer。
 * Sanctum 在未显式配置 provider 时不会校验 tokenable 类型，客户 token 可能越权访问员工接口。
 */
class EnsureStaffUser
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user instanceof User) {
            return response()->json(['message' => '未授权的员工身份'], 401);
        }

        return $next($request);
    }
}
