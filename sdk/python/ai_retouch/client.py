"""AI 修图开放平台 Python SDK（仅依赖标准库）。

用法：
    from ai_retouch import AiRetouchClient

    client = AiRetouchClient("https://your-domain.com", "ak_xxx", "sk_xxx")
    batch = client.create_batch("婚纱批次", ["cutout", "skin_retouch"], images=[...])
    progress = client.batch_progress(batch["batch_no"])
"""
from __future__ import annotations

import hashlib
import hmac
import json
import secrets
import time
import urllib.error
import urllib.parse
import urllib.request
from typing import Any


class AiRetouchError(RuntimeError):
    """开放平台请求失败。"""

    def __init__(self, message: str, status: int | None = None, body: str = ""):
        super().__init__(message)
        self.status = status
        self.body = body


class AiRetouchClient:
    """AK/SK + HMAC-SHA256 签名客户端。

    签名规范（与服务端 AuthenticateApiClient 一致）：
        canonical = METHOD\\nPATH\\nTIMESTAMP\\nNONCE\\nSHA256(body)
        signature = HMAC_SHA256(app_secret, canonical)
    """

    def __init__(
        self,
        base_url: str,
        app_key: str,
        app_secret: str,
        *,
        timeout: float = 30.0,
        webhook_secret: str | None = None,
        opener: Any = None,
    ):
        self.base_url = base_url.rstrip("/")
        self.app_key = app_key
        self.app_secret = app_secret
        self.timeout = timeout
        self.webhook_secret = webhook_secret or app_secret
        self._opener = opener

    # ---------------- 业务接口 ----------------

    def capabilities(self) -> dict:
        return self._request("GET", "/api/v1/open/v1/capabilities")

    def create_batch(
        self,
        name: str,
        capabilities: list[str],
        *,
        images: list[dict] | None = None,
        scene: str | None = None,
        params: dict | None = None,
        **options: Any,
    ) -> dict:
        body: dict[str, Any] = {"name": name, "capabilities": capabilities}
        body.update(options)
        if images is not None:
            body["images"] = images
        if scene is not None:
            body["scene"] = scene
        if params is not None:
            body["params"] = params
        return self._request("POST", "/api/v1/open/v1/batches", body)

    def batch_progress(self, batch_no: str) -> dict:
        return self._request("GET", f"/api/v1/open/v1/batches/{urllib.parse.quote(batch_no, safe='')}")

    def batch_results(self, batch_no: str) -> dict:
        return self._request("GET", f"/api/v1/open/v1/batches/{urllib.parse.quote(batch_no, safe='')}/results")

    def task(self, task_no: str) -> dict:
        return self._request("GET", f"/api/v1/open/v1/tasks/{urllib.parse.quote(task_no, safe='')}")

    def upload_image(self, *, image_base64: str | None = None, image_url: str | None = None,
                     filename: str | None = None, sha256: str | None = None, **options: Any) -> dict:
        """上传图片资产，返回 image_id（可在 create_task 中引用）。"""
        body: dict[str, Any] = dict(options)
        if image_base64 is not None:
            body["image_base64"] = image_base64
        if image_url is not None:
            body["image_url"] = image_url
        if filename is not None:
            body["filename"] = filename
        if sha256 is not None:
            body["sha256"] = sha256
        return self._request("POST", "/api/v1/open/v1/images", body)

    def create_task(self, capability: str, *, image_id: int | None = None,
                    image_url: str | None = None, params: dict | None = None,
                    scene: str | None = None, idempotency_key: str | None = None,
                    **options: Any) -> dict:
        body: dict[str, Any] = {"capability": capability, **options}
        if image_id is not None:
            body["image_id"] = image_id
        if image_url is not None:
            body["image_url"] = image_url
        if params is not None:
            body["params"] = params
        if scene is not None:
            body["scene"] = scene
        headers = {"X-AIGC-Idempotency-Key": idempotency_key} if idempotency_key else None
        return self._request("POST", "/api/v1/open/v1/tasks", body, headers)

    def cancel_task(self, task_no: str) -> dict:
        return self._request("POST", f"/api/v1/open/v1/tasks/{urllib.parse.quote(task_no, safe='')}/cancel")

    def quota(self) -> dict:
        return self._request("GET", "/api/v1/open/v1/quota")

    def result_download(self, image_id: int) -> dict:
        return self._request("GET", f"/api/v1/open/v1/results/{image_id}/download")

    # ---------------- Webhook 验签 ----------------

    def verify_webhook(self, body: str | bytes, timestamp: str | int, signature: str) -> bool:
        """校验 X-AIGC-Signature = HMAC_SHA256(secret, timestamp + body)，时间戳窗口 5 分钟。"""
        try:
            if abs(time.time() - int(timestamp)) > 300:
                return False
        except (TypeError, ValueError):
            return False

        raw = body.encode("utf-8") if isinstance(body, str) else body
        expected = hmac.new(
            self.webhook_secret.encode("utf-8"),
            str(timestamp).encode("utf-8") + raw,
            hashlib.sha256,
        ).hexdigest()
        return hmac.compare_digest(expected, signature)

    # ---------------- 签名请求 ----------------

    def _request(self, method: str, path: str, body: dict | None = None,
                 extra_headers: dict | None = None) -> dict:
        payload = json.dumps(body, ensure_ascii=False, separators=(",", ":")).encode("utf-8") if body is not None else b""
        timestamp = str(int(time.time()))
        nonce = secrets.token_hex(8)
        body_hash = hashlib.sha256(payload).hexdigest()
        canonical = "\n".join([method, path.lstrip("/"), timestamp, nonce, body_hash])
        signature = hmac.new(self.app_secret.encode("utf-8"), canonical.encode("utf-8"), hashlib.sha256).hexdigest()

        request = urllib.request.Request(
            self.base_url + path,
            data=payload if method != "GET" else None,
            method=method,
            headers={
                "X-AIGC-Key": self.app_key,
                "X-AIGC-Timestamp": timestamp,
                "X-AIGC-Nonce": nonce,
                "X-AIGC-Signature": signature,
                "Content-Type": "application/json",
                "Accept": "application/json",
                **(extra_headers or {}),
            },
        )

        try:
            opener = self._opener or urllib.request
            with opener.open(request, timeout=self.timeout) as response:  # type: ignore[attr-defined]
                text = response.read().decode("utf-8")
        except urllib.error.HTTPError as exc:
            text = exc.read().decode("utf-8", errors="replace")
            raise AiRetouchError(f"开放平台请求失败：HTTP {exc.code}", exc.code, text) from exc
        except urllib.error.URLError as exc:
            raise AiRetouchError(f"开放平台请求失败：{exc.reason}") from exc

        try:
            return json.loads(text) if text else {}
        except json.JSONDecodeError:
            return {"raw": text}
