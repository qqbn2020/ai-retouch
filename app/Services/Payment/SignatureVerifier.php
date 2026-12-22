<?php

namespace App\Services\Payment;

/**
 * 支付回调验签工具：微信 V3（AES-256-GCM 解密 + 平台证书验签骨架）
 * 与支付宝（RSA2 验签）。真实密钥缺失时由适配器在沙箱模式下绕过。
 */
class SignatureVerifier
{
    /** 支付宝 RSA2 验签 */
    public static function verifyAlipay(array $payload, string $publicKey): bool
    {
        $sign = $payload['sign'] ?? '';
        $signType = $payload['sign_type'] ?? 'RSA2';
        unset($payload['sign'], $payload['sign_type']);

        ksort($payload);
        $canonical = http_build_query($payload, '', '&', PHP_QUERY_RFC3986);

        $key = self::formatKey($publicKey, false);
        $resource = openssl_pkey_get_public($key);
        if ($resource === false) {
            return false;
        }

        $algo = $signType === 'RSA2' ? OPENSSL_ALGO_SHA256 : OPENSSL_ALGO_SHA1;

        return openssl_verify($canonical, base64_decode($sign), $resource, $algo) === 1;
    }

    /** 微信 V3 回调验签（签名串规范） */
    public static function verifyWechatV3(
        string $timestamp,
        string $nonce,
        string $body,
        string $signature,
        string $serialNo,
        string $publicKey,
    ): bool {
        $message = "{$timestamp}\n{$nonce}\n{$body}\n";
        $resource = openssl_pkey_get_public(self::formatKey($publicKey, false));
        if ($resource === false) {
            return false;
        }

        return openssl_verify($message, base64_decode($signature), $resource, OPENSSL_ALGO_SHA256) === 1;
    }

    /** 微信 V3 资源密文解密（AES-256-GCM） */
    public static function decryptWechatResource(array $resource, string $apiV3Key): ?array
    {
        $ciphertext = base64_decode($resource['ciphertext'] ?? '');
        $nonce = $resource['nonce'] ?? '';
        $associatedData = $resource['associated_data'] ?? '';
        $key = $apiV3Key;

        if (strlen($key) !== 32 || empty($ciphertext)) {
            return null;
        }

        $plain = openssl_decrypt(
            $ciphertext,
            'aes-256-gcm',
            $key,
            OPENSSL_RAW_DATA,
            $nonce,
            $resource['tag'] ?? '',
            $associatedData,
        );

        if ($plain === false) {
            return null;
        }

        $decoded = json_decode($plain, true);

        return is_array($decoded) ? $decoded : null;
    }

    private static function formatKey(string $key, bool $private): string
    {
        if (str_contains($key, '-----BEGIN')) {
            return $key;
        }

        $type = $private ? 'PRIVATE KEY' : 'PUBLIC KEY';
        $lines = str_split(trim($key), 64);

        return "-----BEGIN {$type}-----\n".implode("\n", $lines)."\n-----END {$type}-----";
    }
}
