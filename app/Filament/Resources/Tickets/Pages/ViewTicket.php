<?php

namespace App\Filament\Resources\Tickets\Pages;

use App\Enums\TicketStatus;
use App\Filament\Resources\Tickets\TicketResource;
use App\Models\DiscordChannel;
use App\Models\Ticket;
use App\Models\User;
use App\Services\Ticket\TicketService;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Filament\Support\Icons\Heroicon;

class ViewTicket extends ViewRecord
{
    protected static string $resource = TicketResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('replyPartner')
                ->label('回复伙伴 (对外)')
                ->icon(Heroicon::OutlinedPaperAirplane)
                ->color('primary')
                ->visible(fn (): bool => auth()->user()?->can('update', $this->record) ?? false)
                ->schema([
                    Textarea::make('message')
                        ->label('回复内容（将同步发送至伙伴工单线程）')
                        ->required()
                        ->rows(4),
                ])
                ->action(function (array $data): void {
                    /** @var Ticket $ticket */
                    $ticket = $this->record;
                    /** @var User $actor */
                    $actor = auth()->user();

                    app(TicketService::class)->addReply(
                        ticket: $ticket,
                        message: (string) $data['message'],
                        senderType: 'staff',
                        staffUser: $actor,
                        isInternal: false,
                    );

                    Notification::make()->title('对外回复已发送')->success()->send();
                    $this->record->refresh();
                    $this->refreshFormData(['status', 'first_response_at']);
                }),
            Action::make('addInternalNote')
                ->label('内部备注')
                ->icon(Heroicon::OutlinedLockClosed)
                ->color('warning')
                ->visible(fn (): bool => auth()->user()?->can('update', $this->record) ?? false)
                ->schema([
                    Textarea::make('message')
                        ->label('内部备注（仅后台工作人员可见）')
                        ->required()
                        ->rows(3),
                ])
                ->action(function (array $data): void {
                    /** @var Ticket $ticket */
                    $ticket = $this->record;
                    /** @var User $actor */
                    $actor = auth()->user();

                    app(TicketService::class)->addReply(
                        ticket: $ticket,
                        message: (string) $data['message'],
                        senderType: 'staff',
                        staffUser: $actor,
                        isInternal: true,
                    );

                    Notification::make()->title('已记录内部备注')->success()->send();
                    $this->record->refresh();
                }),
            Action::make('assignStaff')
                ->label('分配专员')
                ->icon(Heroicon::OutlinedUserPlus)
                ->visible(fn (): bool => auth()->user()?->can('update', $this->record) ?? false)
                ->fillForm(fn (): array => [
                    'assigned_to' => $this->record->assigned_to,
                    'target_channel_id' => $this->record->discord_channel_id,
                ])
                ->schema([
                    Select::make('assigned_to')
                        ->label('指派给')
                        ->helperText('仅列出具备该工单处理权限的在职员工；已绑定 Discord ID 的专员将自动在工单私有线程内被 @ 通知并获得接入权限。')
                        ->options(function (): array {
                            /** @var Ticket $ticket */
                            $ticket = $this->record;
                            $ticket->loadMissing('category:id,is_compliance_only');
                            $requiredPermission = $ticket->category?->is_compliance_only
                                ? 'compliance.manage'
                                : 'tickets.manage';

                            return User::query()
                                ->where('is_active', true)
                                ->with('roles.permissions:id,slug')
                                ->orderBy('name')
                                ->get()
                                ->filter(fn (User $user): bool => $user->hasPermission($requiredPermission))
                                ->mapWithKeys(fn (User $user): array => [
                                    $user->getKey() => filled($user->discord_user_id)
                                        ? "{$user->name}（已绑定 Discord）"
                                        : "{$user->name}（仅后台）",
                                ])
                                ->all();
                        })
                        ->searchable()
                        ->nullable(),
                    Select::make('target_channel_id')
                        ->label('分配到频道（可选）')
                        ->helperText('留空或保持原频道则继续使用当前私有线程；选择新频道将在目标频道创建新私有线程并归档旧线程。')
                        ->options(function (): array {
                            /** @var Ticket $ticket */
                            $ticket = $this->record;

                            return DiscordChannel::query()
                                ->where('server_id', $ticket->server_id)
                                ->where('is_active', true)
                                ->whereIn('channel_type', ['text', 'announcement'])
                                ->orderBy('position')
                                ->orderBy('name')
                                ->pluck('name', 'channel_id')
                                ->map(fn (string $name): string => "#{$name}")
                                ->all();
                        })
                        ->searchable()
                        ->nullable(),
                    Textarea::make('notes')
                        ->label('交接说明')
                        ->rows(2),
                ])
                ->action(function (array $data): void {
                    /** @var Ticket $ticket */
                    $ticket = $this->record;
                    /** @var User $actor */
                    $actor = auth()->user();
                    $assignee = filled($data['assigned_to'] ?? null)
                        ? User::query()->find($data['assigned_to'])
                        : null;
                    $targetChannelId = filled($data['target_channel_id'] ?? null)
                        ? (string) $data['target_channel_id']
                        : null;

                    app(TicketService::class)->assignTicket($ticket, $assignee, $actor, $data['notes'] ?? null, $targetChannelId);

                    $this->record->refresh();
                    $this->refreshFormData(['assigned_to', 'status', 'discord_channel_id', 'discord_thread_id']);

                    $body = match (true) {
                        $assignee === null => '已取消当前工单负责人指派。',
                        filled($assignee->discord_user_id) && filled($ticket->discord_thread_id) => "已指派给 {$assignee->name}，并在 Discord 私有线程中 @ 通知该专员。",
                        filled($assignee->discord_user_id) => "已指派给 {$assignee->name}，并记录交接流水。",
                        default => "已指派给 {$assignee->name}（未绑定 Discord ID，仅在后台生效）。",
                    };

                    Notification::make()
                        ->title('工单分配已更新')
                        ->body($body)
                        ->success()
                        ->send();
                }),
            Action::make('changeStatus')
                ->label('变更状态')
                ->icon(Heroicon::OutlinedArrowPath)
                ->visible(fn (): bool => auth()->user()?->can('update', $this->record) ?? false)
                ->fillForm(fn (): array => [
                    'status' => $this->record->status->value,
                ])
                ->schema([
                    Select::make('status')
                        ->label('目标状态')
                        ->options(collect(TicketStatus::cases())->mapWithKeys(
                            fn (TicketStatus $status): array => [$status->value => $status->label()],
                        ))
                        ->required(),
                ])
                ->action(function (array $data): void {
                    /** @var Ticket $ticket */
                    $ticket = $this->record;
                    /** @var User $actor */
                    $actor = auth()->user();

                    app(TicketService::class)->updateStatus($ticket, TicketStatus::from((string) $data['status']), $actor);

                    $this->record->refresh();
                    $this->refreshFormData(['status']);
                    Notification::make()->title('工单状态已更新')->success()->send();
                }),
        ];
    }
}
