<?php

namespace App\Services\Moderation;

use App\Enums\ModerationReviewStatus;
use App\Enums\ModerationRiskLevel;
use App\Enums\ModerationRuleType;
use App\Models\ActivityEvent;
use App\Models\DiscordServer;
use App\Models\ModerationAllowlist;
use App\Models\ModerationEvent;
use App\Models\ModerationKeyword;
use App\Models\ModerationRule;
use App\Models\Partner;
use App\Models\Ticket;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Discord\DiscordBotClient;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

class ModerationService
{
    private const CACHE_KEY_ALLOWLISTS = 'moderation:enabled_allowlists';

    private const CACHE_KEY_RULES = 'moderation:enabled_rules';

    private const CACHE_KEY_KEYWORDS = 'moderation:enabled_keywords';

    public function __construct(
        public AuditLogger $auditLogger,
        public DiscordBotClient $botClient,
    ) {}

    public static function clearCache(): void
    {
        Cache::forget(self::CACHE_KEY_ALLOWLISTS);
        Cache::forget(self::CACHE_KEY_RULES);
        Cache::forget(self::CACHE_KEY_KEYWORDS);
    }

    /**
     * Evaluate an incoming Discord message against active moderation rules.
     *
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    public function evaluateMessage(array $payload): array
    {
        $guildId = (string) $payload['guild_id'];
        $channelId = (string) $payload['channel_id'];
        $discordUserId = (string) $payload['discord_user_id'];
        $username = (string) ($payload['username'] ?? $discordUserId);
        $messageId = isset($payload['discord_message_id']) ? (string) $payload['discord_message_id'] : null;
        $content = (string) ($payload['content'] ?? '');
        /** @var list<string> $roleIds */
        $roleIds = array_values(array_map('strval', $payload['role_ids'] ?? []));

        $server = DiscordServer::query()->firstOrCreate(
            ['guild_id' => $guildId],
            ['name' => "Server {$guildId}", 'is_active' => true],
        );

        Partner::query()
            ->where('server_id', $server->getKey())
            ->where('discord_user_id', $discordUserId)
            ->update(['last_active_at' => now()->utc()]);

        ActivityEvent::query()->create([
            'server_id' => $server->getKey(),
            'channel_id' => $channelId,
            'discord_user_id' => $discordUserId,
            'event_type' => 'message_created',
            'occurred_at' => now()->utc(),
        ]);

        if ((bool) ($payload['is_thread'] ?? false) && $this->isTicketThread($channelId)) {
            return ['flagged' => false];
        }

        if ($this->isActorOrChannelAllowlisted($discordUserId, $roleIds, $channelId)) {
            return ['flagged' => false];
        }

        $parentChannelId = filled($payload['parent_channel_id'] ?? null)
            ? (string) $payload['parent_channel_id']
            : null;
        $extractedDomains = $this->extractNonAllowlistedDomains($content);
        $rules = $this->getEnabledRules();
        $keywords = $this->getEnabledKeywords();

        $matchedRule = null;
        $matchedTerms = [];

        foreach ($rules as $rule) {
            if (! $this->ruleAppliesToChannel($rule, $channelId, $parentChannelId)) {
                continue;
            }

            $terms = $this->evaluateRule($rule, $keywords, $guildId, $discordUserId, $username, $content, $extractedDomains);
            if ($terms === []) {
                continue;
            }

            if ($matchedRule === null || $rule->risk_level->weight() > $matchedRule->risk_level->weight()) {
                $matchedRule = $rule;
                $matchedTerms = $terms;
            }
        }

        if ($matchedRule === null) {
            return ['flagged' => false];
        }

        $actions = $matchedRule->actions_json ?? [];
        $deleteMessage = (bool) ($actions['delete_message'] ?? true);
        $timeoutMinutes = max(0, (int) ($actions['timeout_minutes'] ?? 0));
        $warnUser = (bool) ($actions['warn_user'] ?? true);
        $kickUser = (bool) ($actions['kick_user'] ?? false);
        $notifyCompliance = (bool) ($actions['notify_compliance'] ?? false)
            || in_array($matchedRule->risk_level, [ModerationRiskLevel::High, ModerationRiskLevel::Critical], true);

        $actionLabels = array_values(array_filter([
            $deleteMessage ? 'delete_message' : null,
            $kickUser ? 'kick_user' : null,
            (! $kickUser && $timeoutMinutes > 0) ? "timeout_{$timeoutMinutes}m" : null,
            $warnUser ? 'warn_user' : null,
            $notifyCompliance ? 'notify_compliance' : null,
        ]));

        $now = now()->utc();
        $event = ModerationEvent::query()->create([
            'server_id' => $server->getKey(),
            'channel_id' => $channelId,
            'discord_user_id' => $discordUserId,
            'username' => $username,
            'discord_message_id' => $messageId,
            'rule_id' => $matchedRule->getKey(),
            'matched_content' => Str::limit($content, 2000),
            'matched_terms_json' => $matchedTerms,
            'risk_level' => $matchedRule->risk_level,
            'action_taken' => implode(', ', $actionLabels),
            'review_status' => $notifyCompliance ? ModerationReviewStatus::Escalated : ModerationReviewStatus::Pending,
            'compliance_notified_at' => $notifyCompliance ? $now : null,
            'expires_at' => $now->copy()->addDays(90),
        ]);

        $this->auditLogger->record(
            action: $notifyCompliance ? 'moderation.compliance_escalated' : 'moderation.message_flagged',
            resourceType: ModerationEvent::class,
            resourceId: (string) $event->getKey(),
            after: [
                'rule' => $matchedRule->name,
                'risk_level' => $matchedRule->risk_level->value,
                'discord_user_id' => $discordUserId,
                'channel_id' => $channelId,
                'matched_terms' => $matchedTerms,
                'actions' => $actionLabels,
            ],
            actorType: 'bot',
            actorId: 'discord-bot',
            actorName: 'Discord Bot',
        );

        $complianceChannelId = $server->compliance_channel_id ?: config('discord.compliance_channel_id');

        return [
            'flagged' => true,
            'event_id' => $event->getKey(),
            'rule_name' => $matchedRule->name,
            'rule_type' => (string) $matchedRule->rule_type,
            'risk_level' => $matchedRule->risk_level->value,
            'delete_message' => $deleteMessage,
            'kick_user' => $kickUser,
            'timeout_seconds' => $kickUser ? 0 : ($timeoutMinutes * 60),
            'warning_message' => $warnUser
                ? $this->resolveWarningMessage($matchedRule, $keywords, $matchedTerms)
                : null,
            'compliance_alert' => $notifyCompliance && is_string($complianceChannelId) && $complianceChannelId !== ''
                ? [
                    'channel_id' => $complianceChannelId,
                    'event_id' => $event->getKey(),
                    'rule_name' => $matchedRule->name,
                    'risk_level' => $matchedRule->risk_level->label(),
                    'discord_user_id' => $discordUserId,
                    'username' => $username,
                    'source_channel_id' => $channelId,
                    'matched_terms' => $matchedTerms,
                    'excerpt' => Str::limit($content, 300),
                ]
                : null,
        ];
    }

    public function reviewEvent(
        ModerationEvent $event,
        ModerationReviewStatus $status,
        ?string $notes,
        User $reviewer,
        bool $liftTimeout = false,
    ): void {
        $before = [
            'review_status' => $event->review_status->value,
        ];

        if ($liftTimeout) {
            $event->loadMissing('server');
            $this->botClient->removeMemberTimeout(
                guildId: $event->server->guild_id,
                discordUserId: $event->discord_user_id,
                reason: "PCMS 人工复核解除限制 (#{$event->getKey()})",
            );
        }

        $event->forceFill([
            'review_status' => $status,
            'review_notes' => $notes,
            'reviewed_by' => $reviewer->getKey(),
            'reviewed_at' => now()->utc(),
        ])->save();

        $this->auditLogger->record(
            action: 'moderation.event_reviewed',
            resourceType: ModerationEvent::class,
            resourceId: (string) $event->getKey(),
            before: $before,
            after: [
                'review_status' => $status->value,
                'lift_timeout' => $liftTimeout,
                'notes' => $notes,
            ],
            actor: $reviewer,
        );
    }

    /**
     * @param  list<string>  $roleIds
     */
    private function isActorOrChannelAllowlisted(string $discordUserId, array $roleIds, string $channelId): bool
    {
        $entries = $this->getEnabledAllowlists()
            ->whereIn('allow_type', ['discord_user', 'discord_role', 'channel']);

        foreach ($entries as $entry) {
            $values = preg_split('/[\r\n,，]+/u', trim((string) $entry->value)) ?: [];
            $values = array_values(array_filter(array_map('trim', $values)));

            if ($entry->allow_type === 'discord_user' && in_array($discordUserId, $values, true)) {
                return true;
            }

            if ($entry->allow_type === 'channel' && in_array($channelId, $values, true)) {
                return true;
            }

            if ($entry->allow_type === 'discord_role' && array_intersect($values, $roleIds) !== []) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return list<string>
     */
    private function extractNonAllowlistedDomains(string $content): array
    {
        preg_match_all('/(?:https?:\/\/)?([a-z0-9.-]+\.[a-z]{2,})(?:\/[^\s]*)?/i', $content, $matches);
        $domains = array_values(array_unique(array_map('strtolower', $matches[1] ?? [])));

        if ($domains === []) {
            return [];
        }

        $allowlistedDomains = $this->getEnabledAllowlists()
            ->where('allow_type', 'domain')
            ->pluck('value')
            ->flatMap(static fn (string $value): array => preg_split('/[\r\n,，]+/u', trim($value)) ?: [])
            ->map(static fn (string $value): string => mb_strtolower(trim($value)))
            ->filter()
            ->values()
            ->all();

        return array_values(array_filter($domains, static function (string $domain) use ($allowlistedDomains): bool {
            foreach ($allowlistedDomains as $allowed) {
                if ($domain === $allowed || str_ends_with($domain, ".{$allowed}")) {
                    return false;
                }
            }

            return true;
        }));
    }

    private function ruleAppliesToChannel(ModerationRule $rule, string $channelId, ?string $parentChannelId = null): bool
    {
        $conditions = is_array($rule->conditions_json) ? $rule->conditions_json : [];
        if (($conditions['scope_type'] ?? 'global') !== 'channels') {
            return true;
        }

        $allowedChannelIds = array_values(array_filter(array_map(
            static fn (mixed $id): string => trim((string) $id),
            is_array($conditions['channel_ids'] ?? null) ? $conditions['channel_ids'] : [],
        )));

        if ($allowedChannelIds === []) {
            return true;
        }

        if (in_array($channelId, $allowedChannelIds, true)) {
            return true;
        }

        return $parentChannelId !== null && $parentChannelId !== '' && in_array($parentChannelId, $allowedChannelIds, true);
    }

    /**
     * @param  Collection<int, ModerationKeyword>  $keywords
     * @param  list<string>  $extractedDomains
     * @return list<string>
     */
    private function evaluateRule(
        ModerationRule $rule,
        Collection $keywords,
        string $guildId,
        string $discordUserId,
        string $username,
        string $content,
        array $extractedDomains,
    ): array {
        $conditions = is_array($rule->conditions_json) ? $rule->conditions_json : [];
        $spamFloodEnabled = array_key_exists('spam_flood_enabled', $conditions)
            ? (bool) $conditions['spam_flood_enabled']
            : ((string) $rule->rule_type === ModerationRuleType::SpamFlood->value);

        $matched = $spamFloodEnabled
            ? $this->evaluateSpamFlood($rule, $guildId, $discordUserId, $content)
            : [];
        $lowerContent = mb_strtolower($content);
        $lowerUser = mb_strtolower($username);

        foreach ($keywords as $entry) {
            $belongsToRule = $entry->rule_id === $rule->getKey()
                || ($entry->rule_id === null && $entry->category === (string) $rule->rule_type);

            if (! $belongsToRule) {
                continue;
            }

            $kw = trim($entry->keyword);
            $lowerKw = mb_strtolower($kw);

            $hit = match ($entry->match_type) {
                'exact' => mb_strtolower(trim($content)) === $lowerKw,
                'regex' => @preg_match($kw, $content) === 1,
                'domain' => $this->matchesDomain($lowerKw, $extractedDomains),
                default => mb_strpos($lowerContent, $lowerKw) !== false
                    || ((string) $rule->rule_type === ModerationRuleType::Impersonation->value && mb_strpos($lowerUser, $lowerKw) !== false),
            };

            if ($hit) {
                $matched[] = $kw;
            }
        }

        return array_values(array_unique($matched));
    }

    /**
     * Resolve warning message with 3-tier fallback:
     * keyword custom message -> rule type custom message -> system default.
     *
     * @param  \Illuminate\Support\Collection<int, ModerationKeyword>  $keywords
     * @param  list<string>  $matchedTerms
     */
    private function resolveWarningMessage(
        ModerationRule $matchedRule,
        $keywords,
        array $matchedTerms,
    ): string {
        foreach ($keywords as $entry) {
            $belongsToRule = $entry->rule_id === $matchedRule->getKey()
                || ($entry->rule_id === null && $entry->category === (string) $matchedRule->rule_type);

            if (! $belongsToRule) {
                continue;
            }

            if (in_array(trim($entry->keyword), $matchedTerms, true) && filled($entry->warning_message)) {
                return (string) $entry->warning_message;
            }
        }

        $matchedRule->loadMissing('ruleTypeRecord');
        if (filled($matchedRule->ruleTypeRecord?->warning_message)) {
            return (string) $matchedRule->ruleTypeRecord->warning_message;
        }

        return "您的消息因触发风控规则（{$matchedRule->name}）已被系统拦截处理。如有疑问请联系官方支援频道。";
    }

    /**
     * @param  list<string>  $extractedDomains
     */
    private function matchesDomain(string $targetDomain, array $extractedDomains): bool
    {
        foreach ($extractedDomains as $domain) {
            if ($domain === $targetDomain || str_ends_with($domain, ".{$targetDomain}")) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return list<string>
     */
    private function evaluateSpamFlood(
        ModerationRule $rule,
        string $guildId,
        string $discordUserId,
        string $content,
    ): array {
        $conditions = $rule->conditions_json ?? [];
        $maxRate = max(2, (int) ($conditions['max_messages_per_window'] ?? 5));
        $windowSec = max(5, (int) ($conditions['window_seconds'] ?? 15));
        $maxDuplicates = max(2, (int) ($conditions['max_duplicate_messages'] ?? 3));
        $dupWindowSec = max(10, (int) ($conditions['duplicate_window_seconds'] ?? 60));

        $nowTs = now()->timestamp;
        $rateBucket = intdiv($nowTs, $windowSec);
        $rateKey = "mod_rate:{$guildId}:{$discordUserId}:{$rateBucket}";
        $rateCount = (int) Cache::get($rateKey, 0) + 1;
        Cache::put($rateKey, $rateCount, $windowSec + 5);

        $matches = [];
        if ($rateCount >= $maxRate) {
            $matches[] = "rate_limit:{$rateCount}/{$windowSec}s";
        }

        $normalized = preg_replace('/\s+/', ' ', mb_strtolower(trim($content))) ?? '';
        if ($normalized !== '') {
            $dupBucket = intdiv($nowTs, $dupWindowSec);
            $dupKey = "mod_dup:{$guildId}:{$discordUserId}:{$dupBucket}:".sha1($normalized);
            $dupCount = (int) Cache::get($dupKey, 0) + 1;
            Cache::put($dupKey, $dupCount, $dupWindowSec + 5);

            if ($dupCount >= $maxDuplicates) {
                $matches[] = "duplicate_message:{$dupCount}x";
            }
        }

        return $matches;
    }

    private function isTicketThread(string $channelId): bool
    {
        return Ticket::query()
            ->where('discord_thread_id', $channelId)
            ->exists();
    }

    /**
     * @return Collection<int, ModerationAllowlist>
     */
    private function getEnabledAllowlists(): Collection
    {
        return Cache::remember(
            self::CACHE_KEY_ALLOWLISTS,
            60,
            static fn (): Collection => ModerationAllowlist::query()
                ->where('is_enabled', true)
                ->get(),
        );
    }

    /**
     * @return Collection<int, ModerationRule>
     */
    private function getEnabledRules(): Collection
    {
        return Cache::remember(
            self::CACHE_KEY_RULES,
            60,
            static fn (): Collection => ModerationRule::query()
                ->where('is_enabled', true)
                ->with('ruleTypeRecord')
                ->orderBy('priority')
                ->get(),
        );
    }

    /**
     * @return Collection<int, ModerationKeyword>
     */
    private function getEnabledKeywords(): Collection
    {
        return Cache::remember(
            self::CACHE_KEY_KEYWORDS,
            60,
            static fn (): Collection => ModerationKeyword::query()
                ->where('is_enabled', true)
                ->get(),
        );
    }
}
