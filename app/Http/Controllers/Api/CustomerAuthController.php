<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\Tenant;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

/**
 * 客户交付端鉴权：手机号验证码登录（沙箱固定验证码 123456）。
 * 生产接入短信服务时替换 sendCode 中的写入逻辑即可。
 */
class CustomerAuthController extends Controller
{
    public function sendCode(Request $request): JsonResponse
    {
        $data = $request->validate([
            'phone' => 'required|string|max:30',
            'tenant_id' => 'required|integer|exists:tenants,id',
        ]);

        $code = (string) random_int(100000, 999999);
        if (config('payment.sandbox', true)) {
            $code = '123456';
        }

        Cache::put("customer:code:{$data['tenant_id']}:{$data['phone']}", $code, now()->addMinutes(5));
        // 生产：调用短信网关发送 $code

        return response()->json([
            'message' => '验证码已发送',
            'expires_in' => 300,
            'sandbox_code' => config('payment.sandbox', true) ? $code : null,
        ]);
    }

    public function login(Request $request): JsonResponse
    {
        $data = $request->validate([
            'phone' => 'required|string|max:30',
            'code' => 'required|string|size:6',
            'tenant_id' => 'required|integer|exists:tenants,id',
            'name' => 'sometimes|string|max:100',
        ]);

        $key = "customer:code:{$data['tenant_id']}:{$data['phone']}";
        $expected = Cache::get($key);
        if (! $expected || ! hash_equals($expected, $data['code'])) {
            throw ValidationException::withMessages(['code' => ['验证码错误或已过期']]);
        }
        Cache::forget($key);

        /** @var Tenant $tenant */
        $tenant = Tenant::findOrFail($data['tenant_id']);
        $customer = Customer::firstOrCreate(
            ['tenant_id' => $tenant->id, 'phone' => $data['phone']],
            [
                'name' => $data['name'] ?? '客户'.$data['phone'],
                'password' => Hash::make(bin2hex(random_bytes(16))),
                'status' => 'active',
            ],
        );

        if ($customer->status !== 'active') {
            throw ValidationException::withMessages(['phone' => ['账号已被停用']]);
        }

        $customer->forceFill(['last_login_at' => now()])->save();
        $customer->tokens()->delete();
        $token = $customer->createToken('customer-app')->plainTextToken;

        return response()->json([
            'token' => $token,
            'token_type' => 'Bearer',
            'customer' => [
                'id' => $customer->id,
                'name' => $customer->name,
                'phone' => $customer->phone,
                'tenant_id' => $customer->tenant_id,
            ],
        ]);
    }

    public function me(Request $request): JsonResponse
    {
        /** @var Customer $customer */
        $customer = $request->user();

        return response()->json([
            'id' => $customer->id,
            'name' => $customer->name,
            'phone' => $customer->phone,
            'avatar' => $customer->avatar,
            'tenant_id' => $customer->tenant_id,
        ]);
    }

    public function logout(Request $request): JsonResponse
    {
        $request->user()->currentAccessToken()->delete();

        return response()->json(['message' => '已退出登录']);
    }
}
