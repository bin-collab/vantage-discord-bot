<?php

namespace App\Enums;

enum MemberStatus: string
{
    case Active = 'active';
    case Suspended = 'suspended';
    case Banned = 'banned';
    case Left = 'left';

    public function label(): string
    {
        return match ($this) {
            self::Active => '正常',
            self::Suspended => '限制中',
            self::Banned => '已封禁',
            self::Left => '已退出',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Active => 'success',
            self::Suspended => 'warning',
            self::Banned => 'danger',
            self::Left => 'gray',
        };
    }
}
