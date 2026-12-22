<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    /** 登录并签发 Sanctum token */
    public function login(Request $request): JsonResponse
    {
        $data = $request->validate([
            'account' => 'required|string',
            'password' => 'required|string',
            'device_name' => 'sometimes|string|max:100',
        ]);

        $user = User::where('phone', $data['account'])
            ->orWhere('email', $data['account'])
            ->first();

        if (! $user || ! Hash::check($data['password'], $user->password)) {
            throw ValidationException::withMessages([
                'account' => ['账号或密码错误'],
            ]);
        }

        if ($user->status !== 'active') {
            throw ValidationException::withMessages([
                'account' => ['账号已被停用'],
            ]);
        }

        $user->forceFill(['last_login_at' => now()])->save();
        $user->tokens()->delete();

        $token = $user->createToken($data['device_name'] ?? 'api')->plainTextToken;

        return response()->json([
            'token' => $token,
            'token_type' => 'Bearer',
            'user' => [
                'id' => $user->id,
                'name' => $user->name,
                'phone' => $user->phone,
                'email' => $user->email,
                'tenant_id' => $user->tenant_id,
                'store_id' => $user->store_id,
                'roles' => $user->getRoleNames()->values()->all(),
                'permissions' => $user->getAllPermissions()->pluck('name')->values()->all(),
            ],
        ]);
    }

    public function logout(Request $request): JsonResponse
    {
        $request->user()->currentAccessToken()->delete();

        return response()->json(['message' => '已退出登录']);
    }

    public function me(Request $request): JsonResponse
    {
        $user = $request->user();

        return response()->json([
            'id' => $user->id,
            'name' => $user->name,
            'phone' => $user->phone,
            'email' => $user->email,
            'tenant_id' => $user->tenant_id,
            'store_id' => $user->store_id,
            'roles' => $user->getRoleNames()->values()->all(),
            'permissions' => $user->getAllPermissions()->pluck('name')->values()->all(),
        ]);
    }
}
