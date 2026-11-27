<?php

namespace App\Enums;

enum ChannelAccessMode: string
{
    case None = 'none';
    case Read = 'read';
    case ReadWrite = 'read_write';

    public function label(): string
    {
        return match ($this) {
            self::None => '无权限 (隐藏)',
            self::Read => '仅查看 (只读)',
            self::ReadWrite => '查看并发言 (读写)',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::None => 'danger',
            self::Read => 'warning',
            self::ReadWrite => 'success',
        };
    }
}
