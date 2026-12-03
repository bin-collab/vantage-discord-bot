<?php

namespace App\Services\Content;

use App\Enums\ScheduledMessageStatus;
use App\Models\ScheduledMessage;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Discord\DiscordBotClient;
use Throwable;

class ContentDispatchService
{
    public function __construct(
        public DiscordBotClient $botClient,
        public AuditLogger $auditLogger,
    ) {}

    public function dispatchMessage(ScheduledMessage $message, ?User $actor = null): void
    {
        $message->loadMissing(['server', 'targets.channel.server']);

        if ($message->targets->isEmpty()) {
            $message->forceFill([
                'status' => ScheduledMessageStatus::Failed,
                'last_error' => '未配置任何发送目标频道。',
            ])->save();

            return;
        }

        $message->forceFill(['status' => ScheduledMessageStatus::Sending])->save();

        $allSucceeded = true;
        $errors = [];

        foreach ($message->targets as $target) {
            $channel = $target->channel;
            if ($channel === null || ! $channel->is_active) {
                $target->forceFill([
                    'delivery_status' => 'failed',
                    'error_message' => '目标频道不存在或已停用',
                ])->save();
                $allSucceeded = false;
                $errors[] = '目标频道不可用';

                continue;
            }

            $guildId = $channel->server?->guild_id ?? $message->server?->guild_id ?? (string) config('discord.guild_id');

            $embed = is_array($message->embed_json) ? $message->embed_json : null;
            if ($embed !== null) {
                $hasEmbedContent = filled($embed['title'] ?? null)
                    || filled($embed['description'] ?? null)
                    || (is_array($embed['fields'] ?? null) && $embed['fields'] !== []);
                if (! $hasEmbedContent) {
                    $embed = null;
                }
            }

            try {
                $result = $this->botClient->sendChannelMessage(
                    guildId: $guildId,
                    channelId: $channel->channel_id,
                    content: $message->content,
                    pin: $message->should_pin,
                    unpinPrevious: $message->unpin_previous,
                    embed: $embed,
                );

                $target->forceFill([
                    'delivery_status' => 'sent',
                    'discord_message_id' => isset($result['discord_message_id']) ? (string) $result['discord_message_id'] : null,
                    'error_message' => null,
                    'delivered_at' => now()->utc(),
                ])->save();
            } catch (Throwable $exception) {
                $target->forceFill([
                    'delivery_status' => 'failed',
                    'error_message' => $exception->getMessage(),
                ])->save();
                $allSucceeded = false;
                $errors[] = "{$channel->name}: {$exception->getMessage()}";
            }
        }

        $now = now()->utc();
        $message->forceFill([
            'status' => $allSucceeded ? ScheduledMessageStatus::Sent : ScheduledMessageStatus::Failed,
            'sent_at' => $allSucceeded ? $now : $message->sent_at,
            'last_error' => $errors !== [] ? implode(' | ', $errors) : null,
        ])->save();

        $this->auditLogger->record(
            action: $allSucceeded ? 'content.message_dispatched' : 'content.message_dispatch_failed',
            resourceType: ScheduledMessage::class,
            resourceId: (string) $message->getKey(),
            after: [
                'title' => $message->title,
                'status' => $message->status->value,
                'errors' => $errors,
            ],
            result: $allSucceeded ? 'success' : 'failure',
            actor: $actor,
            actorType: $actor !== null ? 'user' : 'system',
        );
    }

    public function dispatchDueMessages(): int
    {
        $dueMessages = ScheduledMessage::query()
            ->where('status', ScheduledMessageStatus::Scheduled->value)
            ->whereNotNull('scheduled_at')
            ->where('scheduled_at', '<=', now()->utc())
            ->get();

        foreach ($dueMessages as $message) {
            $this->dispatchMessage($message);
        }

        return $dueMessages->count();
    }
}
