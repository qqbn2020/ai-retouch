# AI 供应商适配器接口文档

> 版本：v1.0　｜　适用代码：M2+（`app/Contracts/AiProviderAdapter.php`、`app/Services/Ai/AiGateway.php`）
> 面向对象：后端二次开发人员、第三方 AI 供应商对接工程师
> 配套文档：[M2 配置操作手册](M2-配置操作手册.md)（后台配置步骤）、[数据库设计](数据库设计.md)（配置表字段）

---

## 1. 文档目的与边界

本系统不训练模型，所有修图能力统一通过第三方 AI API 完成。**AI 适配网关是唯一的外部 AI 调用出口**，业务层（工作台、客户端、开放平台）只依赖 `AiProviderAdapter` 契约，不感知具体供应商。

本文档定义两件事：

1. **适配器契约**：开发者实现 `AiProviderAdapter` 时必须遵守的方法签名、入参、返回值、异常与状态语义。
2. **供应商接入规范**：凭证加密、能力编码、参数约定、幂等、超时重试、主备切换与成本记账的对接要求。

拿到任意一家供应商的 API 文档后，按第 8 节步骤编写适配器并在配置表登记即可上线，无需修改业务代码。

---

## 2. 架构位置与调用时序

```
业务层（工作台 / 客户端 / 开放平台 / 单图直调）
    │
    ▼
AiGateway（网关：路由 → 熔断 → 限流 → 重试 → 主备 → 降级 → 记账 → 落库）
    │  RoutingService 解析候选 [provider, mapping] 列表
    │  AdapterFactory 按 provider.code 解析适配器 + 注入解密凭证
    ▼
AiProviderAdapter（本合同：submit / query / healthCheck）
    │
    ▼
第三方 AI API（HTTP / SDK）
```

**网关对单个候选供应商的完整调用序列**（`AiGateway::attemptWithRetry`）：

```
for attempt = 1 .. (1 + provider.retry_times):
    adapter = AdapterFactory.make(provider)
    submitted = adapter.submit(capability, imageUrl, mergedParams, idempotencyKey)
    result    = adapter.query(submitted['task_id'])      // 紧接 submit 调用一次
    breaker.recordSuccess()                              // 无异常即视为成功
    return result
catch Throwable:
    breaker.recordFailure(provider.id, threshold)
    sleep(retry_backoff_ms * attempt)                    // 指数退避
```

**网关行为（M5/M6 更新）**：网关在 `submit()` 之后**立即调用一次 `query()`**，且**不校验 `query()` 的 `status` 是否为 `failed`**（非 `processing` 一律走 `finalizeSuccess()` 落库）。因此：

- 若供应商是**同步返回制**（提交即返回结果），`submit()` 缓存结果，`query()` 直接返回即可（`HttpProviderAdapter` 已实现）；
- 若供应商是**异步任务制**，`query()` 返回 `processing` 时网关会派发 `PollAiTask` 延迟轮询（`AI_POLL_DELAY_SECONDS` / `AI_POLL_MAX_ATTEMPTS`），无需在适配器内部轮询；
- 返回 `failed` 会被误记为成功，适配器应改为**抛 `\RuntimeException`**，由网关进入重试/降级分支；
- **M6 起推荐直接使用配置驱动的 `HttpProviderAdapter`**（后台填 `protocol_config`），仅在协议超出模板能力时再按本文编写专用适配器，见 [M6 真实供应商接入指南](M6-真实供应商接入指南.md)。

---

## 3. 核心契约：`AiProviderAdapter`

文件：`app/Contracts/AiProviderAdapter.php`

```php
namespace App\Contracts;

interface AiProviderAdapter
{
    public function submit(
        string $capability,
        string $imageUrl,
        array $params,
        string $idempotencyKey
    ): array;

    public function query(string $providerTaskId): array;

    public function healthCheck(): bool;
}
```

### 3.1 `submit()` — 提交修图任务

| 参数 | 类型 | 说明 |
|---|---|---|
| `$capability` | string | 能力编码，见第 4.1 节，如 `cutout`、`background_replace` |
| `$imageUrl` | string | 输入图片地址，可公开访问的 HTTP(S) URL 或 data URI，见第 6 节 |
| `$params` | array | 合并后的调用参数 = `ai_provider_capabilities.params`（模型默认参数）与任务参数浅合并，任务参数覆盖同名字段 |
| `$idempotencyKey` | string | 幂等键，形如 `IDEM20261222XXXXXXXX`。**同一任务的所有重试与主备切换中保持不变**，适配器必须透传给供应商 |

**返回值**（关联数组）：

```php
[
    'task_id' => 'vendor_task_123456',   // 必填，供应商侧任务 ID，string，供 query() 使用
    'status'  => 'processing',           // 建议值：processing / succeeded / failed
    'raw'     => [...],                  // 建议保留供应商原始响应（脱敏后），便于排查
]
```

**异常**：调用失败、鉴权失败、超时、HTTP 非 2xx、供应商返回业务错误时，抛出 `\RuntimeException` 或 `\Throwable`，异常信息会写入 `tasks.error_message` 并触发熔断计数。`query()` 抛异常同样计入失败。

### 3.2 `query()` — 查询任务结果

| 参数 | 类型 | 说明 |
|---|---|---|
| `$providerTaskId` | string | `submit()` 返回的 `task_id` |

**返回值**（关联数组）：

```php
[
    'status'    => 'succeeded',                       // 必填：succeeded / failed / processing
    'result_url' => 'https://.../result.png',        // 成功时必填，最终图片可访问 URL
    'error'     => null,                             // 失败时填可读原因
    'raw'       => [...],                            // 建议保留脱敏后的原始响应
]
```

**状态语义**：

| `status` | 网关当前行为 | 适配器应如何处理 |
|---|---|---|
| `succeeded` | 标记任务成功，写 `result_url`、成本、用量 | 正常返回 |
| `failed` | **仍会被当作成功落库**（网关未校验 status） | 不要返回 `failed`，应抛 `\RuntimeException` |
| `processing` | 网关派发 `PollAiTask` 延迟轮询，任务保持 `processing` | 可正常返回 `processing`，由轮询 Job 调 `query()` 直至终态 |

> `processing` 的网关原生轮询已在 M5 落地（见 10.1）；`failed` 不校验仍是明确约束，专用适配器须抛异常。`HttpProviderAdapter` 已在 query 层做 failed → 异常转换。

### 3.3 `healthCheck()` — 连通性测试

- 无参数，返回 `bool`：`true` 表示凭证有效且服务可达，`false` 表示不可用。
- 由 `POST /api/v1/ai/providers/{id}/health-check` 调用；抛异常时接口返回 502 与异常消息，并将 `ai_providers.health_status` 置为 `unhealthy`，同时更新 `last_health_check_at`。
- 建议实现为**轻量请求**（如查询账户余额/能力列表），避免触发计费或耗时任务。

### 3.4 可选方法：`withCredentials()`

`AdapterFactory::make()` 在返回适配器前会检查：

```php
if (method_exists($adapter, 'withCredentials')) {
    $adapter->withCredentials($this->credentials->decrypt($provider));
}
```

适配器实现 `withCredentials(array $credentials): self` 即可拿到解密后的凭证数组。**注意：适配器实例由容器解析，默认可能复用，凭证应在 `withCredentials` 中覆盖而非追加**，避免不同供应商串用凭证。

---

## 4. 标准数据字典

### 4.1 能力编码（`App\Enums\CapabilityCode`）

| 编码 | 名称 | 分类 | 建议参数键（约定，非强制） |
|---|---|---|---|
| `cutout` | 智能抠图 | 基础 | `mask_refine`、`alpha_matting`、`output_format` |
| `background_replace` | 一键换背景 | 基础 | `background_url`、`background_prompt`、`light_match` |
| `composite` | 图像合成 | 基础 | `template_id`、`layout`、`blend_mode` |
| `portrait_retouch` | 人像修复 | 人像 | `strength`、`remove_acne`、`smooth_level` |
| `body_shape` | 美体美型 | 人像 | `waist`、`leg_length`、`strength` |
| `skin_tone` | 肤色统一 | 人像 | `target_tone`、`uniformity`、`preserve_texture` |
| `clothing_reshape` | 服装整形 | 人像 | `wrinkle_remove`、`fit_adjust`、`strength` |
| `hair_removal` | 一键去体毛 | 人像 | `area`、`sensitivity`、`inpaint_strength` |
| `id_photo` | 证件照 | 人像 | `size`、`background_color`、`dress_template` |
| `sea_repair` | 海景修复 | 场景 | `sky_replace`、`water_refine`、`strength` |
| `grass_repair` | 草坪修复 | 场景 | `density`、`color_unify`、`strength` |
| `beach_repair` | 沙滩修复 | 场景 | `sand_refine`、`footprint_remove`、`strength` |
| `color_match` | AI 追色 | 特效 | `reference_url`、`match_strength`、`preserve_skin` |
| `upscale` | 图片放大 | 特效 | `scale`（2/4）、`face_enhance`、`denoise` |
| `effect` | 一键特效 | 特效 | `preset`、`luts`、`intensity` |

参数键为跨供应商约定，便于二次开发复用；实际参数由 `ai_provider_capabilities.params` 与适配器内部映射决定。适配器应对未知参数做忽略或明确报错，不应静默把非法参数透传给供应商。

### 4.2 任务状态映射

系统内部状态（`App\Enums\TaskStatus`）：`created → queued → dispatching → processing → succeeded / failed`，失败重试进入 `retrying`。适配器只需返回第 3.2 节约定的三种状态，无需感知系统状态机。

### 4.3 异常分类建议

网关当前捕获所有 `Throwable` 并视为可重试失败。为便于定位，建议适配器按以下语义抛出 `\RuntimeException`：

| 场景 | 建议异常消息前缀 | 是否建议重试 |
|---|---|---|
| 网络超时 / 连接失败 | `network timeout:` | 是 |
| 供应商 5xx / 429 | `provider busy:` | 是 |
| 供应商任务处理失败 | `provider task failed:` | 视业务而定 |
| 鉴权失败 / 凭证无效 | `auth failed:` | 否（应尽快修配置） |
| 参数不合法 / 能力不支持 | `invalid params:` | 否 |
| 轮询超时 | `poll timeout:` | 是 |

> 网关未区分可重试与不可重试异常。若需要"鉴权失败立即熔断且不重试"，可在 P1 扩展一个 `NonRetryableProviderException`，网关捕获后跳过重试循环。

---

## 5. 鉴权与凭证规范

### 5.1 凭证存储

- `ai_providers.credentials_encrypted` 由 `CredentialService::encrypt()` 使用 Laravel `Encrypter` 加密入库，后台 API 只回显脱敏视图（长度 > 8 的字符串显示前 4 后 4，中间 `****`）。
- 凭证为 JSON 对象，由适配器自行定义键名。推荐统一结构：

```json
{
  "api_key": "sk-xxxxxxxxxxxxxxxx",
  "secret": "optional-secret",
  "access_token": "optional-oauth-token",
  "token_refresh_url": "https://api.vendor.com/oauth/token",
  "token_expires_at": 1790000000
}
```

### 5.2 `auth_type` 取值建议

| 值 | 说明 | 适配器职责 |
|---|---|---|
| `api_key` | `Authorization: Bearer <api_key>` 或 `X-API-Key` | 按供应商文档拼装请求头 |
| `bearer` | OAuth2 Bearer Token | 管理 token 获取与过期刷新 |
| `hmac` | AK/SK 请求签名 | 实现签名算法，注意时间戳与 nonce |
| `oauth` | OAuth2 授权码/客户端凭证 | 获取、缓存、刷新 access_token |

### 5.3 安全要求

- **禁止**将凭证写入日志、异常消息、`raw` 字段或 `tasks.response_summary`。
- HTTPS 为强制要求；`healthCheck()` 与 `submit()` 的超时时间应受 `ai_providers.timeout_seconds`（默认 `config('ai.gateway.default_timeout')` = 30 秒）约束。
- 密钥轮换通过后台覆盖更新凭证即可，无需改代码。

---

## 6. 图片输入与结果输出规范

### 6.1 输入 `imageUrl`

- 必须为供应商可直接访问的 HTTP(S) URL 或 data URI；本地相对路径无效。
- 当前工作台上传使用 `Storage::putFileAs()` 存入 `FILESYSTEM_DISK` 默认 `local` 磁盘，**真实供应商接入前须配置公网可访问的对象存储（OSS/COS）或临时签名 URL**，否则供应商无法拉取原图。
- 建议限制：单图 ≤ 20 MB，格式 JPEG/PNG/WebP，长边按供应商能力校验（可对照 `ai_provider_capabilities.max_image_size` / `supported_formats`）。

### 6.2 输出 `result_url`

- 必须是系统可访问的结果图 URL；网关将其写入 `images.result_path` 与 `tasks.response_summary['result_url']`，工作台原图/结果对比、ZIP 打包下载、客户确认收图均依赖此地址。
- 若供应商返回 base64 图片或只提供下载接口，适配器需负责转存到对象存储并返回持久化 URL；同时建议回写 `tasks.response_summary['result_url']` 之外的必要信息时保持脱敏。
- 结果 URL 的生命周期应覆盖客户交付期，避免出现供应商侧临时链接过期导致收图失败。

---

## 7. 幂等、超时、重试与治理契约

### 7.1 调用治理链路（网关已实现）

| 顺序 | 机制 | 实现位置 | 粒度 / 参数 |
|---|---|---|---|
| 1 | 路由决策 | `RoutingService` | 能力 → 租户 → 门店 → 场景，取最具体规则；策略 `priority` / `weighted` / `round_robin` |
| 2 | 熔断检查 | `CircuitBreaker` | `provider:{id}`，连续失败达 `circuit_breaker_threshold` 打开，TTL 60 秒后半开恢复 |
| 3 | 限流 | `RateLimiter` | `ai:rate:{provider_id}`，`rate_limit_per_minute` 次/分钟 |
| 4 | 重试 | `AiGateway::attemptWithRetry` | `1 + provider.retry_times` 次尝试，退避 `retry_backoff_ms * attempt`（默认 500ms） |
| 5 | 主备切换 | `AiGateway::execute` | 候选列表按序尝试，前一个失败后自动切换下一个 |
| 6 | 降级 | `AiGateway::degrade` | 全部失败时读 `fallback_action`（默认 `original`），标记任务 failed |
| 7 | 成本记账 | `AiGateway::recordUsage` | `cost = ai_provider_capabilities.unit_price`，`charge = 0`，写 `usage_logs` |

### 7.2 幂等要求

- 网关为每个任务生成固定 `idempotency_key`（`IDEM` 前缀），重试与主备切换时不变化。
- 适配器**必须**将其作为供应商侧幂等键（如 `X-Idempotency-Key` 或请求体 `out_trade_no` 类字段）传递；若供应商不支持幂等键，可用 `hash('sha256', $idempotencyKey)` 生成稳定的供应商侧 `client_request_id`，避免重试重复扣费。
- 注意：主备切换会使用**相同幂等键**请求不同供应商，因此幂等键需按供应商隔离（例如 `provider.code . ':' . idempotencyKey`）。

### 7.3 `ai_providers` 字段速查

| 字段 | 用途 | 对应契约 |
|---|---|---|
| `code` | 适配器注册 key，必须与 `config/ai.php` 或容器绑定一致 | `AdapterFactory::make()` |
| `endpoint` | 供应商 API 基址 | 适配器读取 |
| `auth_type` | 鉴权方式 | 适配器读取 |
| `credentials_encrypted` | 加密凭证 | `withCredentials()` 注入 |
| `status` | `active` / `disabled` | 路由仅选 active |
| `priority` | 供应商优先级 | 默认路由排序 |
| `timeout_seconds` | 单次调用超时 | 适配器 Http::timeout() |
| `retry_times` | 单供应商重试次数 | 网关 |
| `rate_limit_per_minute` | 每分钟调用上限 | 网关 |
| `concurrency_limit` | 并发上限 | 网关目前未强制，P1 补齐 |
| `circuit_breaker_threshold` | 连续失败熔断阈值 | 网关 |

`ai_provider_capabilities` 关键字段：`capability_code`、`model_id`、`params`（模型默认参数）、`unit_price`、`max_image_size`、`supported_formats`、`avg_duration_ms`、`quality_score`、`status`。

---

## 8. 接入一家新供应商（完整步骤）

### Step 1：实现适配器

新建 `app/Services/Ai/VendorXAdapter.php`，实现 `AiProviderAdapter` 与 `withCredentials()`。参考第 9 节模板。

### Step 2：注册适配器

方式 A — 配置文件 `config/ai.php`：

```php
'adapters' => [
    'mock' => \App\Services\Ai\MockAdapter::class,
    'vendor_x' => \App\Services\Ai\VendorXAdapter::class,
],
```

方式 B — 服务容器 `AppServiceProvider::register()`：

```php
$this->app->bind('ai.adapter.vendor_x', fn () => new VendorXAdapter());
```

### Step 3：后台创建供应商

```
POST /api/v1/ai/providers
{
  "name": "某供应商",
  "code": "vendor_x",
  "endpoint": "https://api.vendor.com/v1",
  "auth_type": "api_key",
  "credentials": {"api_key": "sk-xxxx", "secret": "..."},
  "priority": 10,
  "timeout_seconds": 30,
  "retry_times": 2,
  "rate_limit_per_minute": 60,
  "concurrency_limit": 5,
  "circuit_breaker_threshold": 5
}
```

调用 `POST /api/v1/ai/providers/{id}/health-check` 验证凭证与可达性。

### Step 4：配置能力映射与路由

```
POST /api/v1/ai/mappings
{
  "ai_provider_id": 1,
  "capability_code": "cutout",
  "model_id": "vendor-cutout-v2",
  "params": {"output_format": "png", "alpha_matting": true},
  "unit_price": 0.05,
  "quality_score": 8
}

POST /api/v1/ai/routing-rules
{
  "capability_code": "cutout",
  "strategy": "priority",
  "rules": [
    {"provider_id": 1, "model_id": "vendor-cutout-v2", "priority": 1, "weight": 100},
    {"provider_id": 2, "model_id": "backup-cutout", "priority": 2, "weight": 0}
  ],
  "fallback_action": "original",
  "enabled": true
}
```

### Step 5：联调与验收

1. 单图直调 `POST /api/v1/gateway/retouch`，确认返回 `status = succeeded` 与有效 `result_url`。
2. 用 `always_fail` / 错误凭证模拟失败，验证主备切换、重试次数、熔断计数与降级。
3. 创建批次跑通 `M3` 全链路：去重 → 入队 → 链式能力 → 进度 → ZIP 下载。
4. 核对 `usage_logs` 成本与 `tasks.duration_ms`、`tasks.error_message`。

---

## 9. 参考实现模板

以下模板演示异步任务型供应商的标准写法（含凭证注入、幂等、轮询、异常语义、超时控制）。实际 URL、字段名按供应商文档替换。

```php
<?php

namespace App\Services\Ai;

use App\Contracts\AiProviderAdapter;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class VendorXAdapter implements AiProviderAdapter
{
    private array $credentials = [];

    private const POLL_INTERVAL_MS = 1000;

    public function withCredentials(array $credentials): self
    {
        $this->credentials = $credentials; // 覆盖，不追加

        return $this;
    }

    public function submit(string $capability, string $imageUrl, array $params, string $idempotencyKey): array
    {
        $endpoint = rtrim(config('ai.vendor_x.endpoint', ''), '/');
        $apiKey = $this->credentials['api_key'] ?? '';
        if ($apiKey === '') {
            throw new RuntimeException('auth failed: missing api_key');
        }

        // 将系统能力编码映射为供应商 model_id；也可从 params['model_id'] 覆盖
        $model = $params['model_id'] ?? $capability;
        $payload = array_merge($params, [
            'model' => $model,
            'image_url' => $imageUrl,
            'client_request_id' => 'vendor_x:'.$idempotencyKey,
        ]);

        $response = Http::withHeaders([
            'Authorization' => 'Bearer '.$apiKey,
            'X-Idempotency-Key' => 'vendor_x:'.$idempotencyKey,
        ])->timeout($this->timeout())->post($endpoint.'/tasks', $payload);

        if ($response->status() === 401 || $response->status() === 403) {
            throw new RuntimeException('auth failed: HTTP '.$response->status());
        }
        if ($response->status() === 429 || $response->serverError()) {
            throw new RuntimeException('provider busy: HTTP '.$response->status());
        }
        if (! $response->successful()) {
            throw new RuntimeException('invalid params: HTTP '.$response->status().' '.$response->body());
        }

        $taskId = $response->json('data.task_id');
        if (! is_string($taskId) || $taskId === '') {
            throw new RuntimeException('provider task_id missing');
        }

        return [
            'task_id' => $taskId,
            'status' => $response->json('data.status', 'processing'),
            'raw' => ['http_status' => $response->status()],
        ];
    }

    public function query(string $providerTaskId): array
    {
        $endpoint = rtrim(config('ai.vendor_x.endpoint', ''), '/');
        $deadline = microtime(true) + $this->timeout();

        // 网关仅调用 query 一次，因此必须在内部轮询至终态
        while (microtime(true) < $deadline) {
            $response = Http::withHeaders([
                'Authorization' => 'Bearer '.($this->credentials['api_key'] ?? ''),
            ])->timeout(10)->get($endpoint.'/tasks/'.$providerTaskId);

            if (! $response->successful()) {
                throw new RuntimeException('provider busy: query HTTP '.$response->status());
            }

            $state = $response->json('data.status');
            if ($state === 'succeeded') {
                return [
                    'status' => 'succeeded',
                    'result_url' => $response->json('data.result_url'),
                    'error' => null,
                    'raw' => ['http_status' => $response->status()],
                ];
            }
            if ($state === 'failed') {
                throw new RuntimeException('provider task failed: '.$response->json('data.error_message', 'unknown'));
            }

            usleep(self::POLL_INTERVAL_MS * 1000);
        }

        throw new RuntimeException('poll timeout: task '.$providerTaskId);
    }

    public function healthCheck(): bool
    {
        $endpoint = rtrim(config('ai.vendor_x.endpoint', ''), '/');
        $response = Http::withHeaders([
            'Authorization' => 'Bearer '.($this->credentials['api_key'] ?? ''),
        ])->timeout(5)->get($endpoint.'/account');

        return $response->successful();
    }

    private function timeout(): int
    {
        return max(5, (int) config('ai.gateway.default_timeout', 30));
    }
}
```

> 模板中的 `config('ai.vendor_x.endpoint')` 可改为从 `ai_providers.endpoint` 读取；由于 `AdapterFactory` 注入的是凭证数组，如需 endpoint 可在 `withCredentials()` 中一并传入，或在配置中按供应商 code 独立配置。

**同步返回型供应商**：`submit()` 拿到结果后存入 `Cache::put("ai:vendor_x:{$taskId}", $resultUrl, now()->addHour())`，`query()` 从缓存读取并返回 `succeeded`。

---

## 10. 扩展点与已知限制

### 10.1 长耗时异步任务（M5 已实现）

`query()` 返回 `processing` 时，网关把任务置为 `processing` 并派发 `app/Jobs/PollAiTask.php` 延迟 Job（默认 5 秒后重投），携带 `provider_task_id`、能力码、参数与上下文；仍处理中则按 `AI_POLL_DELAY_SECONDS` 继续重投，达到 `AI_POLL_MAX_ATTEMPTS` 或失败时走 `degrade()`，成功时复用网关 `finalizeSuccess()` 统一收尾。配置项见 `config/ai.php` 的 `poll` 段。

### 10.2 上传型供应商

若供应商要求先上传图片获取 `file_id` 而非接收 URL，适配器在 `submit()` 内先用 `Http::attach()` 上传 `$imageUrl` 对应的文件内容，再提交任务。注意当前 `$imageUrl` 是 URL 字符串，适配器需自行拉取或读取本地存储。

### 10.3 并发上限与成本口径

- `ai_providers.concurrency_limit` 由 `AiProviderConcurrency`（M5 新增）在网关层强制，与 `BatchConcurrency`（批次级）叠加生效；生产须 `CACHE_STORE=redis` 才能跨队列进程共享计数。
- `usage_logs.cost` 记的是供应商成本（`unit_price`），`charge` 目前恒为 0；对客加价与额度扣减需在 P1 补齐。

### 10.4 AI 标识合规

输出图片须按《人工智能生成合成内容标识办法》添加显式标识与隐式元数据标识。该项属于 M5 合规落地内容，将在结果图交付前统一处理，适配器返回的 `result_url` 为**未经标识的原始结果**，不要由适配器自行加水印。

---

## 11. 相关文件索引

| 文件 | 作用 |
|---|---|
| `app/Contracts/AiProviderAdapter.php` | 适配器契约 |
| `app/Services/Ai/AdapterFactory.php` | 适配器解析与凭证注入 |
| `app/Services/Ai/AiGateway.php` | 网关编排与治理 |
| `app/Services/Ai/RoutingService.php` | 路由决策 |
| `app/Services/Ai/CircuitBreaker.php` | 熔断器 |
| `app/Services/Ai/MockAdapter.php` | Mock 参考实现 |
| `app/Services/Ai/HttpProviderAdapter.php` | 配置驱动的通用 HTTP 适配器（M6，真实供应商首选） |
| `docs/M6-真实供应商接入指南.md` | 协议配置字段与接入步骤 |
| `app/Services/CredentialService.php` | 凭证加解密与脱敏 |
| `app/Enums/CapabilityCode.php` | 15 项能力编码 |
| `app/Enums/TaskStatus.php` | 任务状态机 |
| `config/ai.php` | 适配器注册表与治理默认值 |
| `docs/M2-配置操作手册.md` | 后台配置步骤 |
