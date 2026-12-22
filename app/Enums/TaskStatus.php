<?php

namespace App\Enums;

enum TaskStatus: string
{
    case Created = 'created';
    case Queued = 'queued';
    case Dispatching = 'dispatching';
    case Processing = 'processing';
    case Succeeded = 'succeeded';
    case Failed = 'failed';
    case Retrying = 'retrying';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Created => '已创建',
            self::Queued => '排队中',
            self::Dispatching => '分发中',
            self::Processing => '处理中',
            self::Succeeded => '成功',
            self::Failed => '失败',
            self::Retrying => '重试中',
            self::Cancelled => '已取消',
        };
    }

    public function isTerminal(): bool
    {
        return in_array($this, [self::Succeeded, self::Failed, self::Cancelled], true);
    }
}
