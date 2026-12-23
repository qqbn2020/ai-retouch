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
            if ($class && class_exists($class)) {
                $adapter = app($class);
            } else {
                // 未编写专用适配器时，一律走配置驱动的通用 HTTP 适配器
                if (empty($provider->protocol_config)) {
                    throw new InvalidArgumentException(
                        "供应商 [{$provider->code}] 未注册适配器且缺少协议配置，请在后台填写 protocol_config 或在 config/ai.php 登记适配器"
                    );
                }
                $adapter = app(HttpProviderAdapter::class);
            }
        }

        if (! $adapter instanceof AiProviderAdapter) {
            throw new InvalidArgumentException("供应商 [{$provider->code}] 的适配器未实现 AiProviderAdapter 接口");
        }

        // 让实现 CredentialAware 的适配器拿到解密后的凭证
        if (method_exists($adapter, 'withCredentials')) {
            $adapter->withCredentials($this->credentials->decrypt($provider));
        }
        if (method_exists($adapter, 'withProvider')) {
            $adapter->withProvider($provider);
        }

        return $adapter;
    }
}
