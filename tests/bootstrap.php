<?php

/*
 | 在 OpenSSL 首次初始化前注入最小配置文件，
 | 解决 Windows 环境缺少系统 openssl.cnf 导致 RSA 签名/验签失败的问题。
 | 生产/Linux 环境若已有 openssl.cnf，force=false 不覆盖外部设置。
 */
$fixture = realpath(__DIR__.'/Fixtures/openssl.cnf');
if ($fixture !== false && getenv('OPENSSL_CONF') !== $fixture) {
    putenv('OPENSSL_CONF='.$fixture);
}

require __DIR__.'/../vendor/autoload.php';
