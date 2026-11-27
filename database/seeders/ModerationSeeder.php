<?php

namespace Database\Seeders;

use App\Enums\ModerationRiskLevel;
use App\Enums\ModerationRuleType;
use App\Models\ModerationAllowlist;
use App\Models\ModerationKeyword;
use App\Models\ModerationRule;
use Illuminate\Database\Seeder;

class ModerationSeeder extends Seeder
{
    /**
     * Seed baseline 24/7 moderation rules, keywords, and trusted domain allowlists.
     */
    public function run(): void
    {
        $scamRule = ModerationRule::query()->updateOrCreate(
            ['name' => '诈骗与钓鱼链接拦截'],
            [
                'rule_type' => ModerationRuleType::ScamPhishing,
                'description' => '拦截钓鱼网站、假冒空投、索取助记词/私钥等高危诈骗信息，并自动升级合规团队。',
                'conditions_json' => [
                    'block_unlisted_links' => false,
                ],
                'actions_json' => [
                    'delete_message' => true,
                    'timeout_minutes' => 60,
                    'warn_user' => true,
                    'notify_compliance' => true,
                ],
                'risk_level' => ModerationRiskLevel::Critical,
                'priority' => 10,
                'is_enabled' => true,
            ],
        );

        $competitorRule = ModerationRule::query()->updateOrCreate(
            ['name' => '严禁推广竞争券商'],
            [
                'rule_type' => ModerationRuleType::CompetitorBroker,
                'description' => '禁止在合作伙伴社群内推广竞争券商平台、竞品开户链接或返佣挖角信息。',
                'conditions_json' => [],
                'actions_json' => [
                    'delete_message' => true,
                    'timeout_minutes' => 15,
                    'warn_user' => true,
                    'notify_compliance' => true,
                ],
                'risk_level' => ModerationRiskLevel::High,
                'priority' => 20,
                'is_enabled' => true,
            ],
        );

        $impersonationRule = ModerationRule::query()->updateOrCreate(
            ['name' => '假冒官方客服识别'],
            [
                'rule_type' => ModerationRuleType::Impersonation,
                'description' => '拦截冒充官方客服引导私信处理出入金或索取账号密码的行为。',
                'conditions_json' => [],
                'actions_json' => [
                    'delete_message' => true,
                    'timeout_minutes' => 60,
                    'warn_user' => true,
                    'notify_compliance' => true,
                ],
                'risk_level' => ModerationRiskLevel::High,
                'priority' => 30,
                'is_enabled' => true,
            ],
        );

        $spamRule = ModerationRule::query()->updateOrCreate(
            ['name' => '高频刷屏与重复消息限制'],
            [
                'rule_type' => ModerationRuleType::SpamFlood,
                'description' => '检测短时间内高频发送消息或连续重复刷屏。',
                'conditions_json' => [
                    'max_messages_per_window' => 5,
                    'window_seconds' => 15,
                    'max_duplicate_messages' => 3,
                    'duplicate_window_seconds' => 60,
                ],
                'actions_json' => [
                    'delete_message' => true,
                    'timeout_minutes' => 5,
                    'warn_user' => true,
                    'notify_compliance' => false,
                ],
                'risk_level' => ModerationRiskLevel::Medium,
                'priority' => 40,
                'is_enabled' => true,
            ],
        );

        $keywords = [
            [$scamRule->getKey(), 'scam_phishing', 'claim free airdrop', 'contains'],
            [$scamRule->getKey(), 'scam_phishing', 'seed phrase', 'contains'],
            [$scamRule->getKey(), 'scam_phishing', 'discord-nitro-free', 'contains'],
            [$scamRule->getKey(), 'scam_phishing', 'wallet connect verify', 'contains'],
            [$competitorRule->getKey(), 'competitor_broker', 'exness.com', 'domain'],
            [$competitorRule->getKey(), 'competitor_broker', 'icmarkets.com', 'domain'],
            [$competitorRule->getKey(), 'competitor_broker', 'xm.com', 'domain'],
            [$competitorRule->getKey(), 'competitor_broker', 'pepperstone.com', 'domain'],
            [$competitorRule->getKey(), 'competitor_broker', '换平台返佣', 'contains'],
            [$impersonationRule->getKey(), 'impersonation', 'dm me for official support', 'contains'],
            [$impersonationRule->getKey(), 'impersonation', '官方客服私信', 'contains'],
            [$impersonationRule->getKey(), 'impersonation', '私聊客服解冻', 'contains'],
        ];

        foreach ($keywords as [$ruleId, $category, $keyword, $matchType]) {
            ModerationKeyword::query()->updateOrCreate(
                ['category' => $category, 'keyword' => $keyword],
                [
                    'rule_id' => $ruleId,
                    'match_type' => $matchType,
                    'is_enabled' => true,
                ],
            );
        }

        ModerationAllowlist::query()->updateOrCreate(
            ['allow_type' => 'domain', 'value' => 'vantagemarkets.com'],
            ['notes' => '官方主域名白名单', 'is_enabled' => true],
        );

        ModerationAllowlist::query()->updateOrCreate(
            ['allow_type' => 'domain', 'value' => 'discord.com'],
            ['notes' => 'Discord 官方域名白名单', 'is_enabled' => true],
        );
    }
}
