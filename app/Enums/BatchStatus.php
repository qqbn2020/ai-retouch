<?php

namespace App\Enums;

enum BatchStatus: string
{
    case Created = 'created';
    case Processing = 'processing';
    case Completed = 'completed';
    case Failed = 'failed';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Created => '待处理',
            self::Processing => '处理中',
            self::Completed => '已完成',
            self::Failed => '失败',
            self::Cancelled => '已取消',
        };
    }
}
