# AI 修图开放平台 Java SDK

Java 11+，Maven 构建，仅依赖 Jackson（JSON 解析）。

```bash
mvn clean package
```

```java
import com.airetouch.sdk.AiRetouchClient;
import java.util.*;

AiRetouchClient client = new AiRetouchClient(
    "https://your-domain.com", "ak_xxx", "sk_xxx", "wh_secret_xxx");

Map<String, Object> caps = client.capabilities();
Map<String, Object> batch = client.createBatch(
    "婚纱精修批次",
    List.of("cutout", "skin_retouch"),
    Map.of("scene", "wedding", "params", Map.of("strength", 0.7)));
Map<String, Object> progress = client.batchProgress((String) batch.get("batch_no"));
Map<String, Object> results = client.batchResults((String) batch.get("batch_no"));

// Webhook 接收端验签（传入原始报文字符串）
boolean ok = client.verifyWebhook(rawBody, timestampHeader, signatureHeader);
```

签名头：`X-AIGC-Key / X-AIGC-Timestamp / X-AIGC-Nonce / X-AIGC-Signature`；时间戳 5 分钟窗口，nonce 防重放。
