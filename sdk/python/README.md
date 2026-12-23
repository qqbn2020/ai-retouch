# AI 修图开放平台 Python SDK

仅依赖 Python 标准库（3.9+），无需安装第三方包。

```bash
pip install -e .
```

```python
from ai_retouch import AiRetouchClient, AiRetouchError

client = AiRetouchClient("https://your-domain.com", "ak_xxx", "sk_xxx",
                         webhook_secret="wh_secret_xxx")

# 能力字典
caps = client.capabilities()

# 创建批次（图片项为 {original_path, original_name, sha256} 等字段）
batch = client.create_batch(
    "婚纱精修批次",
    ["cutout", "skin_retouch"],
    scene="wedding",
    images=[{"original_path": "https://oss.example.com/a.jpg", "original_name": "a.jpg"}],
    params={"strength": 0.7},
)

progress = client.batch_progress(batch["batch_no"])
results = client.batch_results(batch["batch_no"])
task = client.task("T20261223...")

# Webhook 接收端验签（Flask / FastAPI 中传原始 body，不要先 json.loads）
ok = client.verify_webhook(raw_body, request.headers["X-AIGC-Timestamp"],
                           request.headers["X-AIGC-Signature"])
```

签名规则：`HMAC_SHA256(app_secret, METHOD\nPATH\nTIMESTAMP\nNONCE\nSHA256(body))`，
请求头 `X-AIGC-Key / X-AIGC-Timestamp / X-AIGC-Nonce / X-AIGC-Signature`，时间戳窗口 5 分钟，nonce 防重放。
