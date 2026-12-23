<?php

use App\Http\Controllers\Api\AdminAuditController;
use App\Http\Controllers\Api\AdminComplianceController;
use App\Http\Controllers\Api\AdminMonitorController;
use App\Http\Controllers\Api\AdminTaskController;
use App\Http\Controllers\Api\AiConfigController;
use App\Http\Controllers\Api\AiProviderController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\BatchController;
use App\Http\Controllers\Api\BillingController;
use App\Http\Controllers\Api\CapabilityController;
use App\Http\Controllers\Api\ContentModerationController;
use App\Http\Controllers\Api\CustomerAuthController;
use App\Http\Controllers\Api\CustomerOrderController;
use App\Http\Controllers\Api\GatewayController;
use App\Http\Controllers\Api\ImageController;
use App\Http\Controllers\Api\OpenApiController;
use App\Http\Controllers\Api\OpenPlatformController;
use App\Http\Controllers\Api\MaterialController;
use App\Http\Controllers\Api\OrganizationController;
use App\Http\Controllers\Api\PaymentCallbackController;
use App\Http\Controllers\Api\UsageController;
use App\Http\Middleware\AuthenticateApiClient;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API Routes — 四端统一入口
|--------------------------------------------------------------------------
| 所有业务接口以 /api/v1 为前缀，Sanctum 鉴权。
| M1: 认证与能力字典 / M2: AI 配置与网关 / M3: 批次与批量修图
| M4: 客户交付端 / 支付回调 / 开放平台（AK/SK 签名）
*/

Route::prefix('v1')->group(function () {
    // 公开接口
    Route::post('/auth/login', [AuthController::class, 'login']);
    // 客户交付端鉴权（独立 guard）
    Route::post('/customer/auth/send-code', [CustomerAuthController::class, 'sendCode']);
    Route::post('/customer/auth/login', [CustomerAuthController::class, 'login']);
    Route::post('/customer/auth/wechat', [CustomerAuthController::class, 'wechatLogin']);
    // 成品图签名下载（链接带有效期）
    Route::get('/customer/deliveries/{image}/download', [CustomerOrderController::class, 'signedDownload']);
    // 支付渠道回调（由渠道服务器调用，自身验签）
    Route::post('/pay/wechat/notify', [PaymentCallbackController::class, 'wechat']);
    Route::post('/pay/alipay/notify', [PaymentCallbackController::class, 'alipay']);
    Route::post('/pay/sandbox/notify', [PaymentCallbackController::class, 'sandbox']);
    Route::get('/health', fn () => response()->json([
        'status' => 'ok',
        'app' => config('app.name'),
        'time' => now()->toISOString(),
    ]));

    // 客户交付端（独立 Customer guard，与员工 token 隔离）
    Route::middleware('auth:customer')->prefix('customer')->group(function () {
        Route::post('/auth/logout', [CustomerAuthController::class, 'logout']);
        Route::get('/auth/me', [CustomerAuthController::class, 'me']);
        Route::get('/orders', [CustomerOrderController::class, 'index']);
        Route::post('/orders', [CustomerOrderController::class, 'store']);
        Route::get('/orders/{order}', [CustomerOrderController::class, 'show']);
        Route::post('/orders/{order}/pay', [CustomerOrderController::class, 'pay']);
        Route::post('/batches/{batch}/confirm', [CustomerOrderController::class, 'confirm']);
        Route::post('/batches/{batch}/revision', [CustomerOrderController::class, 'revision']);
        Route::post('/batches/{batch}/review', [CustomerOrderController::class, 'review']);
        Route::post('/uploads', [CustomerOrderController::class, 'upload']);
        Route::get('/notifications', [CustomerOrderController::class, 'notifications']);
        Route::get('/batches/{batch}/downloads', [CustomerOrderController::class, 'downloads']);
        Route::get('/plans', [BillingController::class, 'availablePlans']);
        Route::get('/templates', [MaterialController::class, 'customerTemplates']);
        Route::get('/service-packages', [MaterialController::class, 'customerPackages']);
    });

    // 开放平台：AK/SK + HMAC 签名鉴权（M4 + M7 核心接口补齐）
    Route::middleware('api.client:image.create')->prefix('open/v1')->group(function () {
        Route::post('/images', [OpenApiController::class, 'uploadImage']);
    });
    Route::middleware('api.client:task.create')->prefix('open/v1')->group(function () {
        Route::post('/batches', [OpenApiController::class, 'createBatch']);
        Route::post('/tasks', [OpenApiController::class, 'createTask']);
    });
    Route::middleware('api.client:task.cancel')->prefix('open/v1')->group(function () {
        Route::post('/tasks/{taskNo}/cancel', [OpenApiController::class, 'cancelTask']);
    });
    Route::middleware('api.client:task.read')->prefix('open/v1')->group(function () {
        Route::get('/capabilities', [OpenApiController::class, 'capabilities']);
        Route::get('/batches/{batchNo}', [OpenApiController::class, 'batch']);
        Route::get('/batches/{batchNo}/results', [OpenApiController::class, 'results']);
        Route::get('/tasks/{taskNo}', [OpenApiController::class, 'task']);
    });
    Route::middleware('api.client:quota.read')->prefix('open/v1')->group(function () {
        Route::get('/quota', [OpenApiController::class, 'quota']);
    });
    Route::middleware('api.client:result.read')->prefix('open/v1')->group(function () {
        Route::get('/results/{image}/download', [OpenApiController::class, 'downloadResult']);
    });

    // 需鉴权接口（员工身份，staff 中间件兜底防止客户 token 越权）
    Route::middleware(['auth:sanctum', 'staff'])->group(function () {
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
            Route::post('/batches/{batch}/pause', [BatchController::class, 'pause']);
            Route::post('/batches/{batch}/resume', [BatchController::class, 'resume']);
            Route::post('/batches/{batch}/priority', [BatchController::class, 'priority']);
            Route::post('/batches/{batch}/assign', [BatchController::class, 'assign']);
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
            Route::get('/ai/protocol-template', [AiProviderController::class, 'protocolTemplate']);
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
            Route::post('/ai/capabilities', [AiConfigController::class, 'storeCapability']);
            Route::delete('/ai/capabilities/{capability}', [AiConfigController::class, 'destroyCapability']);

            // 开放平台配置：AK/SK 客户端与 Webhook
            Route::get('/open/clients', [OpenPlatformController::class, 'clients']);
            Route::post('/open/clients', [OpenPlatformController::class, 'createClient']);
            Route::post('/open/clients/{client}/toggle', [OpenPlatformController::class, 'toggleClient']);
            Route::get('/open/webhooks', [OpenPlatformController::class, 'webhooks']);
            Route::post('/open/webhooks', [OpenPlatformController::class, 'createWebhook']);
            Route::get('/open/webhooks/{webhook}/deliveries', [OpenPlatformController::class, 'deliveries']);
        });

        // 运营监控与看板
        Route::middleware('permission:report.view')->group(function () {
            Route::get('/admin/dashboard', [AdminMonitorController::class, 'dashboard']);
            Route::get('/admin/alerts', [AdminMonitorController::class, 'alerts']);
            Route::post('/admin/alerts/check', [AdminMonitorController::class, 'checkAlerts']);
            // 任务监控：实时列表与 CSV 导出
            Route::get('/admin/tasks', [AdminTaskController::class, 'index']);
            Route::get('/admin/tasks/export', [AdminTaskController::class, 'export']);
        });

        Route::middleware('permission:task.retry')->group(function () {
            Route::post('/admin/tasks/{task}/retry', [AdminTaskController::class, 'retry']);
            Route::post('/admin/tasks/{task}/replay', [AdminTaskController::class, 'replay']);
        });

        // 操作审计
        Route::get('/admin/audit-logs', [AdminAuditController::class, 'index'])
            ->middleware('permission:audit.view');

        // 工作台用量查询：本店额度、消耗明细、成本统计
        Route::get('/usage/summary', [UsageController::class, 'summary']);

        // AI 内容标识合规配置
        Route::middleware('permission:ai.provider.manage')->group(function () {
            Route::get('/admin/label-configs', [AdminComplianceController::class, 'index']);
            Route::put('/admin/label-configs/{labelConfig}', [AdminComplianceController::class, 'update']);
        });

        // 素材与服务组合（M5 剩余项）
        Route::prefix('materials')->group(function () {
            Route::middleware('permission:material.view')->group(function () {
                Route::get('/templates', [MaterialController::class, 'templates']);
                Route::get('/packages', [MaterialController::class, 'packages']);
            });
            Route::middleware('permission:material.manage')->group(function () {
                Route::post('/templates/upload', [MaterialController::class, 'uploadTemplate']);
                Route::post('/templates', [MaterialController::class, 'storeTemplate']);
                Route::put('/templates/{template}', [MaterialController::class, 'updateTemplate']);
                Route::delete('/templates/{template}', [MaterialController::class, 'destroyTemplate']);
                Route::post('/packages', [MaterialController::class, 'storePackage']);
                Route::put('/packages/{servicePackage}', [MaterialController::class, 'updatePackage']);
            });
        });

        // 计费（M5 剩余项）：套餐 / 订阅 / 退款 / 发票 / 对账单
        Route::prefix('billing')->group(function () {
            Route::middleware('permission:billing.view')->group(function () {
                Route::get('/plans', [BillingController::class, 'plans']);
                Route::get('/subscriptions', [BillingController::class, 'subscriptions']);
                Route::get('/refunds', [BillingController::class, 'refunds']);
                Route::get('/invoices', [BillingController::class, 'invoices']);
                Route::get('/statement', [BillingController::class, 'statement']);
            });
            Route::middleware('permission:billing.manage')->group(function () {
                Route::post('/plans', [BillingController::class, 'storePlan']);
                Route::put('/plans/{billingPlan}', [BillingController::class, 'updatePlan']);
                Route::post('/subscriptions', [BillingController::class, 'openSubscription']);
                Route::post('/refunds', [BillingController::class, 'storeRefund']);
                Route::post('/refunds/{refund}/approve', [BillingController::class, 'approveRefund']);
                Route::post('/refunds/{refund}/reject', [BillingController::class, 'rejectRefund']);
                Route::post('/invoices', [BillingController::class, 'storeInvoice']);
                Route::post('/invoices/{invoice}/issue', [BillingController::class, 'issueInvoice']);
            });
        });

        // 组织与权限（M5 剩余项）：租户 / 门店 / 账号 / RBAC 权限矩阵
        Route::prefix('org')->group(function () {
            Route::middleware('permission:tenant.view')->group(function () {
                Route::get('/tenants', [OrganizationController::class, 'tenants']);
            });
            Route::middleware('permission:tenant.manage')->group(function () {
                Route::post('/tenants', [OrganizationController::class, 'storeTenant']);
                Route::put('/tenants/{tenant}', [OrganizationController::class, 'updateTenant']);
            });
            Route::middleware('permission:store.view')->group(function () {
                Route::get('/stores', [OrganizationController::class, 'stores']);
                Route::get('/stores/{store}', [OrganizationController::class, 'showStore']);
            });
            Route::middleware('permission:store.manage')->group(function () {
                Route::post('/stores', [OrganizationController::class, 'storeStore']);
                Route::put('/stores/{store}', [OrganizationController::class, 'updateStore']);
                Route::post('/stores/{store}/toggle', [OrganizationController::class, 'toggleStore']);
            });
            Route::middleware('permission:user.view')->group(function () {
                Route::get('/users', [OrganizationController::class, 'users']);
                Route::get('/roles', [OrganizationController::class, 'roles']);
                Route::get('/permissions', [OrganizationController::class, 'permissions']);
            });
            Route::middleware('permission:user.manage')->group(function () {
                Route::post('/users', [OrganizationController::class, 'storeUser']);
                Route::put('/users/{user}', [OrganizationController::class, 'updateUser']);
                Route::post('/users/{user}/reset-password', [OrganizationController::class, 'resetPassword']);
                Route::post('/users/{user}/roles', [OrganizationController::class, 'syncUserRoles']);
            });
            Route::middleware('permission:role.manage')->group(function () {
                Route::put('/roles/{role}', [OrganizationController::class, 'updateRole']);
            });
        });

        // 内容审核（M5 剩余项）：配置、记录、人工复核
        Route::middleware('permission:moderation.view')->group(function () {
            Route::get('/admin/moderation/configs', [ContentModerationController::class, 'configs']);
            Route::get('/admin/moderation/records', [ContentModerationController::class, 'records']);
            Route::get('/admin/moderation/stats', [ContentModerationController::class, 'stats']);
            Route::post('/admin/moderation/check', [ContentModerationController::class, 'check']);
        });
        Route::middleware('permission:moderation.manage')->group(function () {
            Route::post('/admin/moderation/configs', [ContentModerationController::class, 'storeConfig']);
            Route::put('/admin/moderation/configs/{moderationConfig}', [ContentModerationController::class, 'updateConfig']);
            Route::post('/admin/moderation/records/{contentAudit}/handle', [ContentModerationController::class, 'handle']);
        });
    });
});
