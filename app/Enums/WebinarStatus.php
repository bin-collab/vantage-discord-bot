<?php

namespace App\Enums;

enum WebinarStatus: string
{
    case Draft = 'draft';
    case Scheduled = 'scheduled';
    case Live = 'live';
    case Completed = 'completed';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Draft => '草稿',
            self::Scheduled => '已排程',
            self::Live => '进行中',
            self::Completed => '已结束 (含回顾)',
            self::Cancelled => '已取消',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Draft => 'gray',
            self::Scheduled => 'info',
            self::Live => 'warning',
            self::Completed => 'success',
            self::Cancelled => 'danger',
        };
    }
}
