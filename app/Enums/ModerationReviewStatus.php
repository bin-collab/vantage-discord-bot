<?php

namespace App\Enums;

enum ModerationReviewStatus: string
{
    case Pending = 'pending';
    case Confirmed = 'confirmed';
    case FalsePositive = 'false_positive';
    case Escalated = 'escalated';

    public function label(): string
    {
        return match ($this) {
            self::Pending => '待复核',
            self::Confirmed => '已确认违规',
            self::FalsePositive => '误报撤销',
            self::Escalated => '已升级合规',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Pending => 'warning',
            self::Confirmed => 'danger',
            self::FalsePositive => 'success',
            self::Escalated => 'info',
        };
    }
}
