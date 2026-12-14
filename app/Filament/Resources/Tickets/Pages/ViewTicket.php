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
                ->label(__('tickets.ticket.actions.reply_partner'))
                ->icon(Heroicon::OutlinedPaperAirplane)
                ->color('primary')
                ->visible(fn (): bool => auth()->user()?->can('update', $this->record) ?? false)
                ->schema([
                    Textarea::make('message')
                        ->label(__('tickets.ticket.fields.reply_message'))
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

                    Notification::make()->title(__('tickets.ticket.notifications.reply_sent'))->success()->send();
                    $this->record->refresh();
                    $this->refreshFormData(['status', 'first_response_at']);
                }),
            Action::make('addInternalNote')
                ->label(__('tickets.ticket.actions.add_internal_note'))
                ->icon(Heroicon::OutlinedLockClosed)
                ->color('warning')
                ->visible(fn (): bool => auth()->user()?->can('update', $this->record) ?? false)
                ->schema([
                    Textarea::make('message')
                        ->label(__('tickets.ticket.fields.internal_note_message'))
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

                    Notification::make()->title(__('tickets.ticket.notifications.internal_note_added'))->success()->send();
                    $this->record->refresh();
                }),
            Action::make('assignStaff')
                ->label(__('tickets.ticket.actions.assign_staff'))
                ->icon(Heroicon::OutlinedUserPlus)
                ->visible(fn (): bool => auth()->user()?->can('update', $this->record) ?? false)
                ->fillForm(fn (): array => [
                    'assigned_to' => $this->record->assigned_to,
                    'target_channel_id' => $this->record->discord_channel_id,
                ])
                ->schema([
                    Select::make('assigned_to')
                        ->label(__('tickets.ticket.fields.assign_to'))
                        ->helperText(__('tickets.ticket.fields.assign_to_help'))
                        ->options(function (): array {
                            /** @var Ticket $ticket */
                            $ticket = $this->record;
                            $ticket->loadMissing('category:id,is_compliance_only');

                            return TicketResource::assignableStaffOptions((bool) $ticket->category?->is_compliance_only);
                        })
                        ->searchable()
                        ->nullable(),
                    Select::make('target_channel_id')
                        ->label(__('tickets.ticket.fields.target_channel'))
                        ->helperText(__('tickets.ticket.fields.target_channel_help'))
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
                        ->label(__('tickets.ticket.fields.handover_notes'))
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
                        $assignee === null => __('tickets.ticket.notifications.assignment_cleared'),
                        filled($assignee->discord_user_id) && filled($ticket->discord_thread_id) => __('tickets.ticket.notifications.assigned_with_discord', ['name' => $assignee->name]),
                        filled($assignee->discord_user_id) => __('tickets.ticket.notifications.assigned_with_record', ['name' => $assignee->name]),
                        default => __('tickets.ticket.notifications.assigned_admin_only', ['name' => $assignee->name]),
                    };

                    Notification::make()
                        ->title(__('tickets.ticket.notifications.assignment_updated'))
                        ->body($body)
                        ->success()
                        ->send();
                }),
            Action::make('changeStatus')
                ->label(__('tickets.ticket.actions.change_status'))
                ->icon(Heroicon::OutlinedArrowPath)
                ->visible(fn (): bool => auth()->user()?->can('update', $this->record) ?? false)
                ->fillForm(fn (): array => [
                    'status' => $this->record->status->value,
                ])
                ->schema([
                    Select::make('status')
                        ->label(__('tickets.ticket.fields.target_status'))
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
                    Notification::make()->title(__('tickets.ticket.notifications.status_updated'))->success()->send();
                }),
        ];
    }
}
