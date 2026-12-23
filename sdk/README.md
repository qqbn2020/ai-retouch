# 开放平台 SDK 与开发者工具

| 目录 | 语言 | 依赖 |
|---|---|---|
| `php/` | PHP 8.1+ | Guzzle 7 |
| `python/` | Python 3.9+ | 仅标准库 |
| `nodejs/` | Node.js 18+ | 仅内置 fetch/crypto |
| `java/` | Java 11+ | Jackson（Maven） |
| `postman/` | — | Postman 集合，内置签名 pre-request 脚本 |

统一鉴权规范（详见 `docs/M4-开放平台开发者文档.md`）：

```
canonical   = METHOD \n PATH \n TIMESTAMP \n NONCE \n SHA256(body)
signature   = HMAC_SHA256(app_secret, canonical)
headers     = X-AIGC-Key / X-AIGC-Timestamp / X-AIGC-Nonce / X-AIGC-Signature
```

- `PATH` 为不含前导斜杠的请求路径，如 `api/v1/open/v1/batches`
- `TIMESTAMP` 为 Unix 秒，服务端允许 ±300 秒
- `NONCE` 5 分钟内不可重复（服务端 Cache 防重放）
- `body` 为原始 JSON 字符串，GET 请求为空串

Webhook 验签：`X-AIGC-Signature = HMAC_SHA256(webhook_secret, timestamp + raw_body)`，同样 5 分钟窗口。
各 SDK 均提供 `verifyWebhook` 方法，接收端必须使用**原始报文**而非解析后的对象计算签名。

## 已封装接口（四种语言方法名对照）

| 能力 | PHP | Python | Node.js | Java |
|---|---|---|---|---|
| 能力字典 | `capabilities()` | `capabilities()` | `capabilities()` | `capabilities()` |
| 上传图片 | `uploadImage($data)` | `upload_image(...)` | `uploadImage(body)` | `uploadImage(body)` |
| 创建批次 | `createBatch(...)` | `create_batch(...)` | `createBatch(...)` | `createBatch(...)` |
| 创建单任务 | `createTask(...)` | `create_task(...)` | `createTask(...)` | `createTask(...)` |
| 取消任务 | `cancelTask($no)` | `cancel_task(no)` | `cancelTask(no)` | `cancelTask(no)` |
| 批次进度 / 结果 | `batchProgress` / `batchResults` | `batch_progress` / `batch_results` | `batchProgress` / `batchResults` | `batchProgress` / `batchResults` |
| 任务状态 | `task($no)` | `task(no)` | `task(no)` | `task(no)` |
| 额度查询 | `quota()` | `quota()` | `quota()` | `quota()` |
| 结果下载链接 | `resultDownload($id)` | `result_download(id)` | `resultDownload(id)` | `resultDownload(id)` |

`createTask` 均支持幂等键参数（`X-AIGC-Idempotency-Key`），Python 为 `idempotency_key=`，Node.js 为 `options.idempotencyKey`，Java 为第三个参数，PHP 为第三个参数。Postman 集合内置全部接口与签名脚本，变量需配置 `base_url` / `app_key` / `app_secret`。
