package com.airetouch.sdk;

import com.fasterxml.jackson.core.type.TypeReference;
import com.fasterxml.jackson.databind.ObjectMapper;

import javax.crypto.Mac;
import javax.crypto.spec.SecretKeySpec;
import java.net.URI;
import java.net.URLEncoder;
import java.net.http.HttpClient;
import java.net.http.HttpRequest;
import java.net.http.HttpResponse;
import java.nio.charset.StandardCharsets;
import java.security.MessageDigest;
import java.security.SecureRandom;
import java.time.Duration;
import java.util.HashMap;
import java.util.Map;

/**
 * AI 修图开放平台 Java SDK（Java 11+）。
 *
 * <pre>
 * AiRetouchClient client = new AiRetouchClient("https://your-domain.com", "ak_xxx", "sk_xxx");
 * Map&lt;String, Object&gt; batch = client.createBatch("婚纱批次", List.of("cutout"), Map.of());
 * Map&lt;String, Object&gt; progress = client.batchProgress((String) batch.get("batch_no"));
 * </pre>
 *
 * 签名：HMAC_SHA256(app_secret, METHOD\nPATH\nTIMESTAMP\nNONCE\nSHA256(body))
 */
public class AiRetouchClient {

    public static class AiRetouchException extends RuntimeException {
        private final int status;
        private final String body;

        public AiRetouchException(String message, int status, String body) {
            super(message);
            this.status = status;
            this.body = body;
        }

        public int getStatus() { return status; }
        public String getBody() { return body; }
    }

    private final String baseUrl;
    private final String appKey;
    private final String appSecret;
    private final String webhookSecret;
    private final HttpClient http;
    private final ObjectMapper mapper = new ObjectMapper();
    private final SecureRandom random = new SecureRandom();

    public AiRetouchClient(String baseUrl, String appKey, String appSecret) {
        this(baseUrl, appKey, appSecret, null);
    }

    public AiRetouchClient(String baseUrl, String appKey, String appSecret, String webhookSecret) {
        this.baseUrl = baseUrl.endsWith("/") ? baseUrl.substring(0, baseUrl.length() - 1) : baseUrl;
        this.appKey = appKey;
        this.appSecret = appSecret;
        this.webhookSecret = webhookSecret == null ? appSecret : webhookSecret;
        this.http = HttpClient.newBuilder().connectTimeout(Duration.ofSeconds(10)).build();
    }

    // ---------------- 业务接口 ----------------

    public Map<String, Object> capabilities() {
        return request("GET", "/api/v1/open/v1/capabilities", null);
    }

    public Map<String, Object> createBatch(String name, java.util.List<String> capabilities, Map<String, Object> options) {
        Map<String, Object> body = new HashMap<>();
        body.put("name", name);
        body.put("capabilities", capabilities);
        if (options != null) body.putAll(options);
        return request("POST", "/api/v1/open/v1/batches", body);
    }

    public Map<String, Object> batchProgress(String batchNo) {
        return request("GET", "/api/v1/open/v1/batches/" + encode(batchNo), null);
    }

    public Map<String, Object> batchResults(String batchNo) {
        return request("GET", "/api/v1/open/v1/batches/" + encode(batchNo) + "/results", null);
    }

    public Map<String, Object> task(String taskNo) {
        return request("GET", "/api/v1/open/v1/tasks/" + encode(taskNo), null);
    }

    /** 上传图片资产（image_base64 或 image_url），返回 image_id */
    public Map<String, Object> uploadImage(Map<String, Object> body) {
        return request("POST", "/api/v1/open/v1/images", body);
    }

    /** 创建单张任务；idempotencyKey 非空时附带 X-AIGC-Idempotency-Key */
    public Map<String, Object> createTask(String capability, Map<String, Object> options, String idempotencyKey) {
        Map<String, Object> body = new HashMap<>();
        body.put("capability", capability);
        if (options != null) body.putAll(options);
        Map<String, String> headers = null;
        if (idempotencyKey != null && !idempotencyKey.isEmpty()) {
            headers = new HashMap<>();
            headers.put("X-AIGC-Idempotency-Key", idempotencyKey);
        }
        return request("POST", "/api/v1/open/v1/tasks", body, headers);
    }

    public Map<String, Object> cancelTask(String taskNo) {
        return request("POST", "/api/v1/open/v1/tasks/" + encode(taskNo) + "/cancel", null);
    }

    public Map<String, Object> quota() {
        return request("GET", "/api/v1/open/v1/quota", null);
    }

    public Map<String, Object> resultDownload(long imageId) {
        return request("GET", "/api/v1/open/v1/results/" + imageId + "/download", null);
    }

    /** Webhook 验签：HMAC_SHA256(secret, timestamp + rawBody)，5 分钟窗口。 */
    public boolean verifyWebhook(String rawBody, String timestamp, String signature) {
        try {
            long ts = Long.parseLong(timestamp);
            if (Math.abs(System.currentTimeMillis() / 1000 - ts) > 300) return false;
        } catch (NumberFormatException e) {
            return false;
        }
        String expected = hmacHex(webhookSecret, timestamp + rawBody);
        return MessageDigest.isEqual(
                expected.getBytes(StandardCharsets.UTF_8),
                String.valueOf(signature).getBytes(StandardCharsets.UTF_8));
    }

    // ---------------- 签名请求 ----------------

    private Map<String, Object> request(String method, String path, Map<String, Object> body) {
        return request(method, path, body, null);
    }

    private Map<String, Object> request(String method, String path, Map<String, Object> body, Map<String, String> extraHeaders) {
        try {
            String payload = body == null ? "" : mapper.writeValueAsString(body);
            String timestamp = String.valueOf(System.currentTimeMillis() / 1000);
            byte[] nonceBytes = new byte[8];
            random.nextBytes(nonceBytes);
            String nonce = toHex(nonceBytes);
            String bodyHash = sha256Hex(payload);
            String canonical = String.join("\n", method, path.startsWith("/") ? path.substring(1) : path,
                    timestamp, nonce, bodyHash);
            String signature = hmacHex(appSecret, canonical);

            HttpRequest.Builder builder = HttpRequest.newBuilder()
                    .uri(URI.create(baseUrl + path))
                    .timeout(Duration.ofSeconds(30))
                    .header("X-AIGC-Key", appKey)
                    .header("X-AIGC-Timestamp", timestamp)
                    .header("X-AIGC-Nonce", nonce)
                    .header("X-AIGC-Signature", signature)
                    .header("Content-Type", "application/json")
                    .header("Accept", "application/json");

            if (extraHeaders != null) {
                extraHeaders.forEach(builder::header);
            }

            if ("GET".equals(method)) {
                builder.GET();
            } else {
                builder.method(method, HttpRequest.BodyPublishers.ofString(payload, StandardCharsets.UTF_8));
            }

            HttpResponse<String> response = http.send(builder.build(), HttpResponse.BodyHandlers.ofString(StandardCharsets.UTF_8));
            String text = response.body();
            if (response.statusCode() < 200 || response.statusCode() >= 300) {
                throw new AiRetouchException("开放平台请求失败：HTTP " + response.statusCode(), response.statusCode(), text);
            }
            if (text == null || text.isEmpty()) return new HashMap<>();
            return mapper.readValue(text, new TypeReference<Map<String, Object>>() {});
        } catch (AiRetouchException e) {
            throw e;
        } catch (Exception e) {
            throw new AiRetouchException("开放平台请求失败：" + e.getMessage(), 0, "");
        }
    }

    private static String encode(String value) {
        try {
            return URLEncoder.encode(value, StandardCharsets.UTF_8.name()).replace("+", "%20");
        } catch (Exception e) {
            throw new IllegalArgumentException(e);
        }
    }

    private static String hmacHex(String secret, String message) {
        try {
            Mac mac = Mac.getInstance("HmacSHA256");
            mac.init(new SecretKeySpec(secret.getBytes(StandardCharsets.UTF_8), "HmacSHA256"));
            return toHex(mac.doFinal(message.getBytes(StandardCharsets.UTF_8)));
        } catch (Exception e) {
            throw new IllegalStateException("HMAC 计算失败", e);
        }
    }

    private static String sha256Hex(String value) {
        try {
            return toHex(MessageDigest.getInstance("SHA-256").digest(value.getBytes(StandardCharsets.UTF_8)));
        } catch (Exception e) {
            throw new IllegalStateException("SHA-256 计算失败", e);
        }
    }

    private static String toHex(byte[] bytes) {
        StringBuilder sb = new StringBuilder(bytes.length * 2);
        for (byte b : bytes) sb.append(String.format("%02x", b));
        return sb.toString();
    }
}
