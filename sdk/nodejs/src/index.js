import { createHmac, createHash, randomBytes, timingSafeEqual } from 'node:crypto';

/** 开放平台请求失败异常。 */
export class AiRetouchError extends Error {
  constructor(message, status = null, body = '') {
    super(message);
    this.name = 'AiRetouchError';
    this.status = status;
    this.body = body;
  }
}

/**
 * AI 修图开放平台 Node.js SDK（Node 18+，仅用内置 fetch/crypto）。
 *
 * 签名：HMAC_SHA256(app_secret, METHOD\nPATH\nTIMESTAMP\nNONCE\nSHA256(body))
 */
export class AiRetouchClient {
  constructor(baseUrl, appKey, appSecret, options = {}) {
    this.baseUrl = baseUrl.replace(/\/$/, '');
    this.appKey = appKey;
    this.appSecret = appSecret;
    this.timeout = options.timeout ?? 30000;
    this.webhookSecret = options.webhookSecret ?? appSecret;
    this.fetchImpl = options.fetch ?? globalThis.fetch;
  }

  capabilities() {
    return this.#request('GET', '/api/v1/open/v1/capabilities');
  }

  createBatch(name, capabilities, options = {}) {
    const body = { name, capabilities, ...options };
    return this.#request('POST', '/api/v1/open/v1/batches', body);
  }

  batchProgress(batchNo) {
    return this.#request('GET', `/api/v1/open/v1/batches/${encodeURIComponent(batchNo)}`);
  }

  batchResults(batchNo) {
    return this.#request('GET', `/api/v1/open/v1/batches/${encodeURIComponent(batchNo)}/results`);
  }

  task(taskNo) {
    return this.#request('GET', `/api/v1/open/v1/tasks/${encodeURIComponent(taskNo)}`);
  }

  /** 上传图片资产（image_base64 或 image_url），返回 image_id */
  uploadImage(body) {
    return this.#request('POST', '/api/v1/open/v1/images', body);
  }

  /** 创建单张任务，可传 idempotencyKey 实现幂等 */
  createTask(capability, options = {}) {
    const { idempotencyKey, ...rest } = options;
    const headers = idempotencyKey ? { 'X-AIGC-Idempotency-Key': idempotencyKey } : null;
    return this.#request('POST', '/api/v1/open/v1/tasks', { capability, ...rest }, headers);
  }

  cancelTask(taskNo) {
    return this.#request('POST', `/api/v1/open/v1/tasks/${encodeURIComponent(taskNo)}/cancel`);
  }

  quota() {
    return this.#request('GET', '/api/v1/open/v1/quota');
  }

  resultDownload(imageId) {
    return this.#request('GET', `/api/v1/open/v1/results/${encodeURIComponent(imageId)}/download`);
  }

  /** Webhook 验签：X-AIGC-Signature = HMAC_SHA256(secret, timestamp + rawBody)，5 分钟窗口。 */
  verifyWebhook(rawBody, timestamp, signature) {
    const ts = Number(timestamp);
    if (!Number.isFinite(ts) || Math.abs(Date.now() / 1000 - ts) > 300) return false;
    const expected = createHmac('sha256', this.webhookSecret)
      .update(String(timestamp)).update(typeof rawBody === 'string' ? rawBody : rawBody.toString('utf8'))
      .digest('hex');
    const a = Buffer.from(expected, 'utf8');
    const b = Buffer.from(String(signature), 'utf8');
    return a.length === b.length && timingSafeEqual(a, b);
  }

  async #request(method, path, body = null, extraHeaders = null) {
    const payload = body === null ? '' : JSON.stringify(body);
    const timestamp = String(Math.floor(Date.now() / 1000));
    const nonce = randomBytes(8).toString('hex');
    const bodyHash = createHash('sha256').update(payload).digest('hex');
    const canonical = [method, path.replace(/^\//, ''), timestamp, nonce, bodyHash].join('\n');
    const signature = createHmac('sha256', this.appSecret).update(canonical).digest('hex');

    const controller = new AbortController();
    const timer = setTimeout(() => controller.abort(), this.timeout);

    try {
      const response = await this.fetchImpl(this.baseUrl + path, {
        method,
        headers: {
          'X-AIGC-Key': this.appKey,
          'X-AIGC-Timestamp': timestamp,
          'X-AIGC-Nonce': nonce,
          'X-AIGC-Signature': signature,
          'Content-Type': 'application/json',
          Accept: 'application/json',
          ...(extraHeaders || {}),
        },
        body: method === 'GET' ? undefined : payload,
        signal: controller.signal,
      });
      const text = await response.text();
      if (!response.ok) {
        throw new AiRetouchError(`开放平台请求失败：HTTP ${response.status}`, response.status, text);
      }
      try {
        return text ? JSON.parse(text) : {};
      } catch {
        return { raw: text };
      }
    } finally {
      clearTimeout(timer);
    }
  }
}

export default AiRetouchClient;
