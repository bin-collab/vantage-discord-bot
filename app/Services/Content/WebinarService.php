<?php

namespace App\Services\Content;

use App\Enums\WebinarStatus;
use App\Models\DiscordServer;
use App\Models\Partner;
use App\Models\User;
use App\Models\Webinar;
use App\Models\WebinarAttendance;
use App\Models\WebinarRegistration;
use App\Services\AI\LlmClient;
use App\Services\Audit\AuditLogger;
use App\Services\Discord\DiscordBotClient;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

class WebinarService
{
    public function __construct(
        public DiscordBotClient $botClient,
        public AuditLogger $auditLogger,
        public LlmClient $llmClient,
    ) {}

    public function registerPartner(Webinar $webinar, string $discordUserId, ?string $username = null, string $source = 'discord'): WebinarRegistration
    {
        $partnerId = $webinar->server_id !== null
            ? Partner::query()->where('server_id', $webinar->server_id)->where('discord_user_id', $discordUserId)->value('id')
            : null;

        return WebinarRegistration::query()->updateOrCreate(
            ['webinar_id' => $webinar->getKey(), 'discord_user_id' => $discordUserId],
            [
                'partner_id' => $partnerId,
                'username' => $username,
                'source' => $source,
                'registered_at' => now()->utc(),
            ],
        );
    }

    public function recordAttendance(
        Webinar $webinar,
        string $discordUserId,
        string $source = 'checkin',
        ?int $durationMinutes = null,
    ): WebinarAttendance {
        $partnerId = $webinar->server_id !== null
            ? Partner::query()->where('server_id', $webinar->server_id)->where('discord_user_id', $discordUserId)->value('id')
            : null;

        return WebinarAttendance::query()->updateOrCreate(
            ['webinar_id' => $webinar->getKey(), 'discord_user_id' => $discordUserId],
            [
                'partner_id' => $partnerId,
                'source' => $source,
                'attended' => true,
                'duration_minutes' => $durationMinutes,
                'checked_in_at' => now()->utc(),
            ],
        );
    }

    public function processDueReminders(): int
    {
        $now = now()->utc();
        $processed = 0;

        $webinars = Webinar::query()
            ->where('status', WebinarStatus::Scheduled->value)
            ->whereNotNull('announce_channel_id')
            ->with(['announceChannel.server', 'server'])
            ->get();

        foreach ($webinars as $webinar) {
            $channel = $webinar->announceChannel;
            if ($channel === null) {
                continue;
            }
            $guildId = $channel->server?->guild_id ?? $webinar->server?->guild_id ?? (string) config('discord.guild_id');
            if ($guildId === '') {
                continue;
            }

            $minutesUntilStart = $now->diffInMinutes($webinar->start_at, false);

            if ($minutesUntilStart <= 1440 && $minutesUntilStart > 60 && $webinar->reminded_24h_at === null) {
                if ($this->sendWebinarEmbed($guildId, $channel->channel_id, $webinar, '24 小时开播提醒', 0x0284C7)) {
                    $webinar->forceFill(['reminded_24h_at' => $now])->save();
                    $processed++;
                }

                continue;
            }

            if ($minutesUntilStart <= 60 && $minutesUntilStart > 0 && $webinar->reminded_1h_at === null) {
                if ($this->sendWebinarEmbed($guildId, $channel->channel_id, $webinar, '1 小时开播倒计时提醒', 0xF59E0B)) {
                    $webinar->forceFill(['reminded_1h_at' => $now])->save();
                    $processed++;
                }

                continue;
            }

            if ($minutesUntilStart <= 0 && $webinar->started_notified_at === null) {
                if ($this->sendWebinarEmbed($guildId, $channel->channel_id, $webinar, '网络研讨会正在进行中', 0x16A34A)) {
                    $webinar->forceFill([
                        'status' => WebinarStatus::Live,
                        'started_notified_at' => $now,
                    ])->save();
                    $processed++;
                }
            }
        }

        return $processed;
    }

    public function publishRecap(Webinar $webinar, ?User $actor = null, bool $pin = true): void
    {
        if (blank($webinar->recording_url) && blank($webinar->summary)) {
            throw new RuntimeException('请先填写录影链接或重点回顾摘要后再发布。');
        }

        $webinar->loadMissing(['announceChannel.server', 'server']);
        $channel = $webinar->announceChannel;
        if ($channel === null) {
            throw new RuntimeException('该研讨会未配置发布频道。');
        }

        $guildId = $channel->server?->guild_id ?? $webinar->server?->guild_id ?? (string) config('discord.guild_id');

        $fields = [];
        if (filled($webinar->speaker)) {
            $fields[] = ['name' => '主讲人', 'value' => $webinar->speaker, 'inline' => true];
        }
        if (filled($webinar->recording_url)) {
            $fields[] = ['name' => '回放录影', 'value' => $webinar->recording_url, 'inline' => false];
        }

        $this->botClient->sendChannelMessage(
            guildId: $guildId,
            channelId: $channel->channel_id,
            content: "📺 **【研讨会回顾】{$webinar->title}**",
            pin: $pin,
            unpinPrevious: false,
            embed: [
                'title' => "{$webinar->title} — 录影与重点回顾",
                'description' => $webinar->summary ?: '录影已上线，欢迎合作伙伴点击链接观看回放。',
                'color' => 0x2563EB,
                'url' => $webinar->recording_url,
                'fields' => $fields,
            ],
        );

        $webinar->forceFill([
            'status' => WebinarStatus::Completed,
            'recap_published_at' => now()->utc(),
        ])->save();

        $this->auditLogger->record(
            action: 'webinar.recap_published',
            resourceType: Webinar::class,
            resourceId: (string) $webinar->getKey(),
            after: [
                'title' => $webinar->title,
                'recording_url' => $webinar->recording_url,
            ],
            actor: $actor,
            actorType: $actor !== null ? 'user' : 'system',
        );
    }

    public function generateSummaryDraft(Webinar $webinar): string
    {
        $notes = trim((string) ($webinar->summary ?: $webinar->description ?: $webinar->title));
        $result = $this->llmClient->chat(
            [
                [
                    'role' => 'user',
                    'content' => "请把以下网络研讨会信息整理为适合发布在 Discord 合作伙伴社群的「重点回顾」摘要（包含 3-5 条要点，语言专业简洁，严禁包含任何交易建议或收益承诺）：\n\n标题：{$webinar->title}\n主讲人：{$webinar->speaker}\n原始资料：\n{$notes}",
                ],
            ],
            '你是 Vantage 合作伙伴社群运营助手，只整理活动要点回顾，严禁提供任何投资或交易建议。',
        );

        return $result['content'];
    }

    public function resolveActiveWebinarForCheckin(?string $guildId = null): ?Webinar
    {
        $serverId = $guildId !== null
            ? DiscordServer::query()->where('guild_id', $guildId)->value('id')
            : null;

        return Webinar::query()
            ->when($serverId !== null, fn ($q) => $q->where('server_id', $serverId))
            ->whereIn('status', [WebinarStatus::Live->value, WebinarStatus::Scheduled->value])
            ->where('start_at', '<=', now()->utc()->addMinutes(30))
            ->orderByDesc('start_at')
            ->first();
    }

    private function sendWebinarEmbed(string $guildId, string $channelId, Webinar $webinar, string $badgeTitle, int $color): bool
    {
        try {
            $startLocal = $webinar->start_at->copy()->setTimezone($webinar->timezone ?: 'UTC')->format('Y-m-d H:i')." ({$webinar->timezone})";
            $fields = [
                ['name' => '时间', 'value' => $startLocal, 'inline' => true],
            ];
            if (filled($webinar->speaker)) {
                $fields[] = ['name' => '主讲人', 'value' => $webinar->speaker, 'inline' => true];
            }
            if (filled($webinar->meeting_url)) {
                $fields[] = ['name' => '参会链接', 'value' => $webinar->meeting_url, 'inline' => false];
            }

            $this->botClient->sendChannelMessage(
                guildId: $guildId,
                channelId: $channelId,
                content: "📣 **【{$badgeTitle}】{$webinar->title}**",
                pin: false,
                unpinPrevious: false,
                embed: [
                    'title' => $webinar->title,
                    'description' => Str::limit((string) ($webinar->description ?? ''), 800),
                    'color' => $color,
                    'url' => $webinar->meeting_url,
                    'fields' => $fields,
                ],
            );

            $this->auditLogger->record(
                action: 'webinar.reminder_sent',
                resourceType: Webinar::class,
                resourceId: (string) $webinar->getKey(),
                after: ['stage' => $badgeTitle],
                actorType: 'system',
            );

            return true;
        } catch (Throwable $exception) {
            $this->auditLogger->record(
                action: 'webinar.reminder_failed',
                resourceType: Webinar::class,
                resourceId: (string) $webinar->getKey(),
                after: ['stage' => $badgeTitle, 'error' => $exception->getMessage()],
                result: 'failure',
                actorType: 'system',
            );

            return false;
        }
    }
}
