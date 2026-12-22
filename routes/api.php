<?php

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\CapabilityController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API Routes — 四端统一入口
|--------------------------------------------------------------------------
| 所有业务接口以 /api 为前缀，Sanctum 鉴权。
| M1 仅提供认证与能力字典；批次/任务/AI 配置接口在 M2-M4 逐步开放。
*/

Route::prefix('v1')->group(function () {
    // 公开接口
    Route::post('/auth/login', [AuthController::class, 'login']);
    Route::get('/health', fn () => response()->json([
        'status' => 'ok',
        'app' => config('app.name'),
        'time' => now()->toISOString(),
    ]));

    // 需鉴权接口
    Route::middleware('auth:sanctum')->group(function () {
        Route::post('/auth/logout', [AuthController::class, 'logout']);
        Route::get('/auth/me', [AuthController::class, 'me']);
        Route::get('/capabilities', [CapabilityController::class, 'index']);
    });
});
