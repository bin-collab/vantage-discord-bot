<?php

namespace App\Enums;

enum ChannelAccessMode: string
{
    case None = 'none';
    case Read = 'read';
    case ReadWrite = 'read_write';

    public function label(): string
    {
        return __('enums.channel_access_mode.'.$this->value);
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
