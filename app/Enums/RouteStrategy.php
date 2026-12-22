<?php

namespace App\Enums;

enum RouteStrategy: string
{
    case Priority = 'priority';
    case Weighted = 'weighted';
    case RoundRobin = 'round_robin';

    public function label(): string
    {
        return match ($this) {
            self::Priority => '优先级',
            self::Weighted => '权重轮询',
            self::RoundRobin => '轮询',
        };
    }
}
