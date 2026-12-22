<?php

namespace App\Services;

/**
 * 业务单号生成：日期 + 随机串，短且可读，带前缀区分类型。
 */
class NoGenerator
{
    public static function generate(string $prefix): string
    {
        return strtoupper($prefix).date('YmdHis').strtoupper(bin2hex(random_bytes(3)));
    }

    public static function batchNo(): string
    {
        return self::generate('B');
    }

    public static function taskNo(): string
    {
        return self::generate('T');
    }

    public static function orderNo(): string
    {
        return self::generate('O');
    }

    public static function paymentNo(): string
    {
        return self::generate('P');
    }

    public static function revisionNo(): string
    {
        return self::generate('R');
    }
}
