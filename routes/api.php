<?php

use App\Http\Controllers\Api\AiConfigController;
use App\Http\Controllers\Api\AiProviderController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\BatchController;
use App\Http\Controllers\Api\CapabilityController;
use App\Http\Controllers\Api\GatewayController;
use App\Http\Controllers\Api\ImageController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API Routes — 四端统一入口
|--------------------------------------------------------------------------
| 所有业务接口以 /api/v1 为前缀，Sanctum 鉴权。
| M1: 认证与能力字典 / M2: AI 配置与网关 / M3+: 批次与批量修图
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

        // AI 网关（修图师可直接调用）
        Route::post('/gateway/retouch', [GatewayController::class, 'submit']);
        Route::get('/gateway/tasks/{taskNo}', [GatewayController::class, 'show']);

        // 影楼工作台：批次与批量修图主流程（M3）
        Route::middleware('permission:batch.view')->group(function () {
            Route::get('/batches', [BatchController::class, 'index']);
            Route::get('/batches/{batch}', [BatchController::class, 'show']);
            Route::get('/batches/{batch}/progress', [BatchController::class, 'progress']);
            Route::get('/batches/{batch}/results', [BatchController::class, 'results']);
            Route::get('/batches/{batch}/download', [BatchController::class, 'download']);
            Route::get('/images/{image}', [ImageController::class, 'show'])->middleware('permission:task.view');
        });

        Route::middleware('permission:batch.create')->group(function () {
            Route::post('/batches', [BatchController::class, 'store']);
            Route::post('/batches/{batch}/images', [BatchController::class, 'addImages']);
            Route::post('/batches/{batch}/upload', [BatchController::class, 'upload']);
        });

        Route::middleware('permission:batch.manage')->group(function () {
            Route::put('/batches/{batch}', [BatchController::class, 'update']);
            Route::delete('/batches/{batch}', [BatchController::class, 'destroy']);
            Route::post('/batches/{batch}/start', [BatchController::class, 'start']);
            Route::post('/batches/{batch}/retry-failed', [BatchController::class, 'retryFailed']);
            Route::post('/batches/{batch}/review', [BatchController::class, 'review']);
            Route::post('/images/{image}/review', [ImageController::class, 'review']);
            Route::post('/images/{image}/note', [ImageController::class, 'note']);
        });

        Route::middleware('permission:task.retry')->group(function () {
            Route::post('/images/{image}/retouch', [ImageController::class, 'retouch']);
            Route::post('/images/{image}/retry', [ImageController::class, 'retry']);
        });

        // AI 配置（运营后台，权限由 permission 中间件控制）
        Route::middleware('permission:ai.provider.view')->group(function () {
            Route::get('/ai/providers', [AiProviderController::class, 'index']);
            Route::get('/ai/providers/{provider}', [AiProviderController::class, 'show']);
            Route::post('/ai/providers/{provider}/health-check', [AiProviderController::class, 'healthCheck']);
            Route::get('/ai/mappings', [AiConfigController::class, 'mappings']);
            Route::get('/ai/capabilities', [AiConfigController::class, 'capabilities']);
            Route::get('/ai/routing-rules', [AiConfigController::class, 'routingRules']);
            Route::get('/ai/presets', [AiConfigController::class, 'presets']);
        });

        Route::middleware('permission:ai.provider.manage')->group(function () {
            Route::post('/ai/providers', [AiProviderController::class, 'store']);
            Route::put('/ai/providers/{provider}', [AiProviderController::class, 'update']);
            Route::delete('/ai/providers/{provider}', [AiProviderController::class, 'destroy']);
            Route::post('/ai/mappings', [AiConfigController::class, 'storeMapping']);
            Route::delete('/ai/mappings/{mapping}', [AiConfigController::class, 'deleteMapping']);
            Route::put('/ai/capabilities/{capability}', [AiConfigController::class, 'updateCapability']);
            Route::post('/ai/routing-rules', [AiConfigController::class, 'storeRoutingRule']);
            Route::put('/ai/routing-rules/{rule}', [AiConfigController::class, 'updateRoutingRule']);
            Route::delete('/ai/routing-rules/{rule}', [AiConfigController::class, 'deleteRoutingRule']);
            Route::post('/ai/presets', [AiConfigController::class, 'storePreset']);
        });
    });
});
