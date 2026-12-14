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
        return __('enums.moderation_review_status.'.$this->value);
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
