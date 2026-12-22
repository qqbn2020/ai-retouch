<?php

namespace App\Services\Ai;

use App\Contracts\AiProviderAdapter;
use App\Models\AiProvider;
use App\Services\CredentialService;
use InvalidArgumentException;

/**
 * 根据供应商配置解析适配器实例。
 * 优先查 config('ai.adapters')，其次查容器绑定 ai.adapter.{code}。
 */
class AdapterFactory
{
    public function __construct(private readonly CredentialService $credentials) {}

    public function make(AiProvider $provider): AiProviderAdapter
    {
        $binding = 'ai.adapter.'.$provider->code;

        if (app()->bound($binding)) {
            $adapter = app($binding);
        } else {
            $class = config("ai.adapters.{$provider->code}");
            if (! $class || ! class_exists($class)) {
                throw new InvalidArgumentException("供应商 [{$provider->code}] 未注册适配器，请在 config/ai.php 或容器中登记");
            }
            $adapter = app($class);
        }

        if (! $adapter instanceof AiProviderAdapter) {
            throw new InvalidArgumentException("供应商 [{$provider->code}] 的适配器未实现 AiProviderAdapter 接口");
        }

        // 让实现 CredentialAware 的适配器拿到解密后的凭证
        if (method_exists($adapter, 'withCredentials')) {
            $adapter->withCredentials($this->credentials->decrypt($provider));
        }

        return $adapter;
    }
}
