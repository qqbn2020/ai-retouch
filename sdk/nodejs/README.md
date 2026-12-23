# AI 修图开放平台 Node.js SDK

要求 Node.js 18+（使用内置 `fetch` 与 `crypto`，无第三方依赖）。

```js
import { AiRetouchClient } from './src/index.js';

const client = new AiRetouchClient('https://your-domain.com', 'ak_xxx', 'sk_xxx', {
  webhookSecret: 'wh_secret_xxx',
});

const caps = await client.capabilities();
const batch = await client.createBatch('婚纱精修批次', ['cutout', 'skin_retouch'], {
  scene: 'wedding',
  images: [{ original_path: 'https://oss.example.com/a.jpg', original_name: 'a.jpg' }],
  params: { strength: 0.7 },
});
const progress = await client.batchProgress(batch.batch_no);
const results = await client.batchResults(batch.batch_no);

// Express 中需保留原始 body（express.raw 或自定义 verify）
const ok = client.verifyWebhook(rawBody, req.headers['x-aigc-timestamp'], req.headers['x-aigc-signature']);
```

签名头：`X-AIGC-Key / X-AIGC-Timestamp / X-AIGC-Nonce / X-AIGC-Signature`，时间戳 5 分钟有效，nonce 5 分钟内不可重复。
