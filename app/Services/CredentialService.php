<?php

namespace App\Services;

use App\Models\AiProvider;
use Illuminate\Contracts\Encryption\Encrypter;

/**
 * 供应商密钥加密存储服务：写库前加密、使用时解密，后台永不回显明文。
 */
class CredentialService
{
    public function __construct(private readonly Encrypter $encrypter) {}

    /** 将明文凭证数组加密为可入库字符串 */
    public function encrypt(array $credentials): string
    {
        return $this->encrypter->encryptString(json_encode($credentials, JSON_UNESCAPED_UNICODE));
    }

    /** 解密为凭证数组；失败返回空数组，避免异常泄漏 */
    public function decrypt(AiProvider $provider): array
    {
        if (blank($provider->credentials_encrypted)) {
            return [];
        }

        try {
            $json = $this->encrypter->decryptString($provider->credentials_encrypted);
            return json_decode($json, true) ?: [];
        } catch (\Throwable) {
            return [];
        }
    }

    /** 通用字符串解密（开放平台 API Secret 等） */
    public function decryptString(string $encrypted): string
    {
        try {
            return $this->encrypter->decryptString($encrypted);
        } catch (\Throwable) {
            return '';
        }
    }

    /** 通用字符串加密 */
    public function encryptString(string $value): string
    {
        return $this->encrypter->encryptString($value);
    }

    /** 后台展示用的脱敏视图 */
    public function masked(AiProvider $provider): array
    {
        return collect($this->decrypt($provider))
            ->map(fn ($value) => is_string($value) && strlen($value) > 8
                ? substr($value, 0, 4).'****'.substr($value, -4)
                : '****')
            ->all();
    }
}
