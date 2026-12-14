<?php

namespace App\Enums;

enum ModerationRuleType: string
{
    case CompetitorBroker = 'competitor_broker';
    case ScamPhishing = 'scam_phishing';
    case Impersonation = 'impersonation';
    case SpamFlood = 'spam_flood';
    case SensitiveKeyword = 'sensitive_keyword';

    public function label(): string
    {
        return __('enums.moderation_rule_type.'.$this->value);
    }

    public function color(): string
    {
        return match ($this) {
            self::CompetitorBroker => 'danger',
            self::ScamPhishing => 'danger',
            self::Impersonation => 'warning',
            self::SpamFlood => 'info',
            self::SensitiveKeyword => 'gray',
        };
    }
}
