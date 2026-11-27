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
        return match ($this) {
            self::CompetitorBroker => '竞争券商推广',
            self::ScamPhishing => '诈骗与钓鱼链接',
            self::Impersonation => '假冒官方客服',
            self::SpamFlood => '刷屏与重复消息',
            self::SensitiveKeyword => '敏感与违禁词',
        };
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
