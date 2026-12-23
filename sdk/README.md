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
