<?php

namespace App\Services\Ticket;

use App\Enums\TicketPriority;
use App\Enums\TicketStatus;
use App\Models\DiscordServer;
use App\Models\Partner;
use App\Models\Ticket;
use App\Models\TicketAssignment;
use App\Models\TicketCategory;
use App\Models\TicketMessage;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Discord\DiscordBotClient;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

class TicketService
{
    public function __construct(
        public AuditLogger $auditLogger,
        public DiscordBotClient $botClient,
    ) {}

    /**
     * Create a support or compliance ticket and record its opening message.
     *
     * @param  array<string, mixed>  $data
     */
    public function createTicket(array $data, ?User $actor = null): Ticket
    {
        $ticket = DB::transaction(function () use ($data, $actor): Ticket {
            $category = TicketCategory::query()
                ->with('defaultAssignee.roles.permissions:id,slug')
                ->findOrFail($data['category_id']);
            $serverId = $data['server_id'] ?? DiscordServer::query()->where('is_active', true)->value('id');
            $partnerId = $data['partner_id'] ?? null;

            if ($partnerId === null && filled($data['discord_user_id'] ?? null) && $serverId !== null) {
                $partnerId = Partner::query()
                    ->where('server_id', $serverId)
                    ->where('discord_user_id', (string) $data['discord_user_id'])
                    ->value('id');
            }

            $priority = $data['priority'] ?? $category->default_priority;
            if ($priority instanceof TicketPriority) {
                $priority = $priority->value;
            }

            $defaultChannelId = filled($category->default_channel_id) ? (string) $category->default_channel_id : null;
            $source = (string) ($data['source'] ?? 'discord');
            $discordChannelId = $defaultChannelId !== null && $source === 'discord'
                ? $defaultChannelId
                : (filled($data['discord_channel_id'] ?? null) ? (string) $data['discord_channel_id'] : $defaultChannelId);

            $requiredPermission = $category->is_compliance_only ? 'compliance.manage' : 'tickets.manage';
            $defaultAssignee = null;
            if (filled($data['assigned_to'] ?? null)) {
                $defaultAssignee = User::query()->where('is_active', true)->find($data['assigned_to']);
            } elseif (
                $category->defaultAssignee !== null
                && $category->defaultAssignee->is_active
                && $category->defaultAssignee->hasPermission($requiredPermission)
            ) {
                $defaultAssignee = $category->defaultAssignee;
            }

            $now = now()->utc();
            $ticket = Ticket::query()->create([
                'ticket_number' => $this->generateTicketNumber(),
                'server_id' => $serverId,
                'partner_id' => $partnerId,
                'discord_user_id' => $data['discord_user_id'] ?? null,
                'discord_channel_id' => $discordChannelId,
                'discord_thread_id' => $data['discord_thread_id'] ?? null,
                'category_id' => $category->getKey(),
                'assigned_to' => $defaultAssignee?->getKey(),
                'subject' => (string) $data['subject'],
                'description' => (string) $data['description'],
                'priority' => $priority,
                'status' => $defaultAssignee !== null ? TicketStatus::Assigned : TicketStatus::New,
                'source' => $source,
                'sla_due_at' => $now->copy()->addMinutes(max(15, $category->sla_first_response_minutes)),
            ]);

            TicketMessage::query()->create([
                'ticket_id' => $ticket->getKey(),
                'sender_type' => $actor !== null ? 'staff' : 'partner',
                'sender_id' => $actor !== null ? (string) $actor->getKey() : ($data['discord_user_id'] ?? null),
                'sender_name' => $actor?->name ?? ($data['sender_name'] ?? 'Partner'),
                'message' => (string) $data['description'],
                'is_internal' => false,
            ]);

            if ($defaultAssignee !== null) {
                TicketAssignment::query()->create([
                    'ticket_id' => $ticket->getKey(),
                    'assigned_from' => null,
                    'assigned_to' => $defaultAssignee->getKey(),
                    'assigned_by' => $actor?->getKey(),
                    'notes' => '系统按工单分类默认配置自动指派',
                    'created_at' => $now,
                ]);

                TicketMessage::query()->create([
                    'ticket_id' => $ticket->getKey(),
                    'sender_type' => 'system',
                    'sender_id' => null,
                    'sender_name' => '系统自动指派',
                    'message' => "【自动指派】已按分类默认配置指派给 {$defaultAssignee->name} 跟进处理。",
                    'is_internal' => true,
                ]);
            }

            $this->auditLogger->record(
                action: 'ticket.created',
                resourceType: Ticket::class,
                resourceId: (string) $ticket->getKey(),
                after: [
                    'ticket_number' => $ticket->ticket_number,
                    'category' => $category->code,
                    'priority' => $priority,
                    'source' => $ticket->source,
                    'assigned_to' => $defaultAssignee?->getKey(),
                    'discord_channel_id' => $discordChannelId,
                ],
                actor: $actor,
                actorType: $actor !== null ? 'user' : 'bot',
                actorId: $actor === null ? ($data['discord_user_id'] ?? 'discord-bot') : null,
                actorName: $actor === null ? ($data['sender_name'] ?? 'Discord Partner') : null,
            );

            return $ticket;
        });

        if (
            ! ($data['defer_discord_thread'] ?? false)
            && blank($ticket->discord_thread_id)
            && filled($ticket->discord_channel_id)
            && filled($ticket->discord_user_id)
        ) {
            $ticket->loadMissing(['server', 'assignee']);
            if ($ticket->server !== null) {
                $assignee = $ticket->assignee;
                $assigneeNotice = $assignee !== null
                    ? "\n📌 本工单已自动指派给专员 {$this->formatAssigneeMention($assignee)} 跟进处理。"
                    : '';

                try {
                    $threadRes = $this->botClient->createTicketThread(
                        guildId: $ticket->server->guild_id,
                        channelId: (string) $ticket->discord_channel_id,
                        payload: [
                            'thread_name' => "ticket-{$ticket->ticket_number}",
                            'ticket_number' => $ticket->ticket_number,
                            'subject' => $ticket->subject,
                            'partner_discord_id' => $ticket->discord_user_id,
                            'staff_discord_id' => $assignee?->discord_user_id,
                            'welcome_text' => "您好 <@{$ticket->discord_user_id}>，您的工单 **{$ticket->ticket_number}**（{$ticket->subject}）已创建。{$assigneeNotice}",
                        ],
                    );

                    if (filled($threadRes['thread_id'] ?? null)) {
                        $ticket->forceFill([
                            'discord_channel_id' => (string) ($threadRes['channel_id'] ?? $ticket->discord_channel_id),
                            'discord_thread_id' => (string) $threadRes['thread_id'],
                        ])->save();
                    }
                } catch (Throwable $exception) {
                    Log::warning('Failed to auto-create Discord ticket thread from category default channel', [
                        'ticket_id' => $ticket->getKey(),
                        'discord_channel_id' => $ticket->discord_channel_id,
                        'error' => $exception->getMessage(),
                    ]);
                }
            }
        }

        return $ticket;
    }

    public function assignTicket(
        Ticket $ticket,
        ?User $assignee,
        User $actor,
        ?string $notes = null,
        ?string $targetChannelId = null,
    ): void {
        $previousAssigneeId = $ticket->assigned_to;
        $previousChannelId = $ticket->discord_channel_id;
        $previousThreadId = $ticket->discord_thread_id;

        $newStatus = match (true) {
            $ticket->status === TicketStatus::New && $assignee !== null => TicketStatus::Assigned,
            $ticket->status === TicketStatus::Assigned && $assignee === null => TicketStatus::New,
            default => $ticket->status,
        };

        $ticket->forceFill([
            'assigned_to' => $assignee?->getKey(),
            'status' => $newStatus,
        ])->save();

        $shouldRouteToChannel = filled($targetChannelId)
            && ($targetChannelId !== $previousChannelId || blank($previousThreadId));

        if ($shouldRouteToChannel) {
            $ticket->loadMissing('server');
            if ($ticket->server !== null) {
                $assigneeMention = $this->formatAssigneeMention($assignee);
                $partnerMention = filled($ticket->discord_user_id) ? "<@{$ticket->discord_user_id}> " : '';

                try {
                    $threadRes = $this->botClient->createTicketThread(
                        guildId: $ticket->server->guild_id,
                        channelId: (string) $targetChannelId,
                        payload: [
                            'thread_name' => "ticket-{$ticket->ticket_number}",
                            'ticket_number' => $ticket->ticket_number,
                            'subject' => $ticket->subject,
                            'partner_discord_id' => $ticket->discord_user_id,
                            'staff_discord_id' => $assignee?->discord_user_id,
                            'previous_thread_id' => $previousThreadId,
                            'welcome_text' => "📌 {$partnerMention}工单 **{$ticket->ticket_number}**（{$ticket->subject}）已分配至本频道，由专员 {$assigneeMention} 跟进处理。",
                        ],
                    );

                    $ticket->forceFill([
                        'discord_channel_id' => (string) ($threadRes['channel_id'] ?? $targetChannelId),
                        'discord_thread_id' => isset($threadRes['thread_id']) ? (string) $threadRes['thread_id'] : $previousThreadId,
                    ])->save();
                } catch (Throwable $exception) {
                    Log::warning('Failed to create ticket thread in target Discord channel', [
                        'ticket_id' => $ticket->getKey(),
                        'target_channel_id' => $targetChannelId,
                        'error' => $exception->getMessage(),
                    ]);
                }
            }
        } elseif ($assignee !== null && filled($assignee->discord_user_id) && filled($ticket->discord_thread_id)) {
            try {
                $ticket->loadMissing('server');
                if ($ticket->server !== null) {
                    $this->botClient->sendChannelMessage(
                        guildId: $ticket->server->guild_id,
                        channelId: (string) $ticket->discord_thread_id,
                        content: "📌 工单 **{$ticket->ticket_number}** 已指派给专员 <@{$assignee->discord_user_id}>（{$assignee->name}）跟进处理。",
                    );
                }
            } catch (Throwable $exception) {
                Log::warning('Failed to notify assigned staff in Discord ticket thread', [
                    'ticket_id' => $ticket->getKey(),
                    'assignee_id' => $assignee->getKey(),
                    'discord_thread_id' => $ticket->discord_thread_id,
                    'error' => $exception->getMessage(),
                ]);
            }
        }

        TicketAssignment::query()->create([
            'ticket_id' => $ticket->getKey(),
            'assigned_from' => $previousAssigneeId,
            'assigned_to' => $assignee?->getKey(),
            'assigned_by' => $actor->getKey(),
            'notes' => $notes,
            'created_at' => now()->utc(),
        ]);

        $handoffText = $assignee !== null
            ? "【工单指派】由 {$actor->name} 指派给 {$assignee->name} 处理"
            : "【工单指派】由 {$actor->name} 取消当前专员指派";
        if ($shouldRouteToChannel && $ticket->discord_channel_id === $targetChannelId) {
            $handoffText .= "\n目标频道 ID：{$targetChannelId}";
        }
        if (filled($notes)) {
            $handoffText .= "\n交接说明：{$notes}";
        }

        TicketMessage::query()->create([
            'ticket_id' => $ticket->getKey(),
            'sender_type' => 'staff',
            'sender_id' => (string) $actor->getKey(),
            'sender_name' => $actor->name,
            'message' => $handoffText,
            'is_internal' => true,
        ]);

        $this->auditLogger->record(
            action: 'ticket.assigned',
            resourceType: Ticket::class,
            resourceId: (string) $ticket->getKey(),
            before: [
                'assigned_to' => $previousAssigneeId,
                'discord_channel_id' => $previousChannelId,
                'discord_thread_id' => $previousThreadId,
            ],
            after: [
                'assigned_to' => $assignee?->getKey(),
                'discord_channel_id' => $ticket->discord_channel_id,
                'discord_thread_id' => $ticket->discord_thread_id,
                'notes' => $notes,
            ],
            actor: $actor,
        );
    }

    public function addReply(
        Ticket $ticket,
        string $message,
        string $senderType,
        ?User $staffUser = null,
        ?string $senderName = null,
        bool $isInternal = false,
        ?string $discordMessageId = null,
        bool $relayToDiscord = true,
    ): TicketMessage {
        $entry = TicketMessage::query()->create([
            'ticket_id' => $ticket->getKey(),
            'sender_type' => $senderType,
            'sender_id' => $staffUser !== null ? (string) $staffUser->getKey() : $ticket->discord_user_id,
            'sender_name' => $staffUser?->name ?? $senderName ?? ($senderType === 'staff' ? 'Support Staff' : 'Partner'),
            'message' => $message,
            'is_internal' => $isInternal,
            'discord_message_id' => $discordMessageId,
        ]);

        if ($senderType === 'staff' && ! $isInternal) {
            $updates = [];
            if ($ticket->first_response_at === null) {
                $updates['first_response_at'] = now()->utc();
            }
            if (in_array($ticket->status, [TicketStatus::New, TicketStatus::Assigned, TicketStatus::InProgress], true)) {
                $updates['status'] = TicketStatus::WaitingPartner;
            }
            if ($updates !== []) {
                $ticket->forceFill($updates)->save();
            }

            $targetChannelId = $ticket->discord_thread_id ?: null;
            if ($relayToDiscord && $targetChannelId !== null) {
                try {
                    $ticket->loadMissing('server');
                    if ($ticket->server !== null) {
                        $this->botClient->sendChannelMessage(
                            guildId: $ticket->server->guild_id,
                            channelId: $targetChannelId,
                            content: "**[{$ticket->ticket_number}] 专员回复（{$entry->sender_name}）**：\n{$message}",
                        );
                    }
                } catch (Throwable $exception) {
                    Log::warning('Failed to relay staff ticket reply to Discord thread', [
                        'ticket_id' => $ticket->getKey(),
                        'ticket_number' => $ticket->ticket_number,
                        'discord_thread_id' => $targetChannelId,
                        'error' => $exception->getMessage(),
                    ]);

                    $this->auditLogger->record(
                        action: 'ticket.discord_relay_failed',
                        resourceType: Ticket::class,
                        resourceId: (string) $ticket->getKey(),
                        after: [
                            'ticket_number' => $ticket->ticket_number,
                            'discord_thread_id' => $targetChannelId,
                            'message_id' => $entry->getKey(),
                            'error' => $exception->getMessage(),
                        ],
                        result: 'failure',
                        actor: $staffUser,
                        actorType: $staffUser !== null ? 'user' : 'system',
                    );
                }
            }
        } elseif ($senderType === 'partner' && $ticket->status === TicketStatus::WaitingPartner) {
            $ticket->forceFill(['status' => TicketStatus::InProgress])->save();
        }

        $this->auditLogger->record(
            action: $isInternal ? 'ticket.internal_note_added' : 'ticket.replied',
            resourceType: Ticket::class,
            resourceId: (string) $ticket->getKey(),
            after: [
                'sender_type' => $senderType,
                'is_internal' => $isInternal,
                'message_id' => $entry->getKey(),
            ],
            actor: $staffUser,
            actorType: $staffUser !== null ? 'user' : 'bot',
            actorId: $staffUser === null ? ($ticket->discord_user_id ?? 'partner') : null,
            actorName: $staffUser === null ? ($senderName ?? 'Discord Partner') : null,
        );

        return $entry;
    }

    public function updateStatus(Ticket $ticket, TicketStatus $status, User $actor): void
    {
        $before = ['status' => $ticket->status->value];
        $now = now()->utc();

        $updates = ['status' => $status];
        if ($status === TicketStatus::Resolved && $ticket->resolved_at === null) {
            $updates['resolved_at'] = $now;
        }
        if ($status === TicketStatus::Closed && $ticket->closed_at === null) {
            $updates['closed_at'] = $now;
            $updates['resolved_at'] ??= $now;
        }
        if (in_array($status, [TicketStatus::InProgress, TicketStatus::Assigned, TicketStatus::New], true)) {
            $updates['closed_at'] = null;
        }

        $ticket->forceFill($updates)->save();

        $this->auditLogger->record(
            action: 'ticket.status_changed',
            resourceType: Ticket::class,
            resourceId: (string) $ticket->getKey(),
            before: $before,
            after: ['status' => $status->value],
            actor: $actor,
        );
    }

    private function generateTicketNumber(): string
    {
        $prefix = 'PCMS-'.now()->utc()->format('Ym').'-';
        $nextSeq = Ticket::query()->where('ticket_number', 'like', "{$prefix}%")->count() + 1;
        $attempts = 0;

        do {
            $suffix = $nextSeq > 9999 || $attempts > 10 ? '-'.Str::upper(Str::random(4)) : '';
            $candidate = $prefix.str_pad((string) $nextSeq, 4, '0', STR_PAD_LEFT).$suffix;
            $exists = Ticket::query()->where('ticket_number', $candidate)->exists();
            $nextSeq++;
            $attempts++;
        } while ($exists);

        return $candidate;
    }

    private function formatAssigneeMention(?User $assignee): string
    {
        if ($assignee === null) {
            return '支援团队';
        }

        return filled($assignee->discord_user_id)
            ? "<@{$assignee->discord_user_id}>（{$assignee->name}）"
            : $assignee->name;
    }
}
