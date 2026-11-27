<?php

namespace App\Filament\Resources\Tickets\Pages;

use App\Enums\TicketStatus;
use App\Filament\Resources\Tickets\TicketResource;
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
                }),
            Action::make('assignStaff')
                ->label('分配专员')
                ->icon(Heroicon::OutlinedUserPlus)
                ->visible(fn (): bool => auth()->user()?->can('update', $this->record) ?? false)
                ->fillForm(fn (): array => [
                    'assigned_to' => $this->record->assigned_to,
                ])
                ->schema([
                    Select::make('assigned_to')
                        ->label('指派给')
                        ->options(fn (): array => User::query()->where('is_active', true)->pluck('name', 'id')->all())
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

                    app(TicketService::class)->assignTicket($ticket, $assignee, $actor, $data['notes'] ?? null);

                    Notification::make()->title('工单分配已更新')->success()->send();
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

                    Notification::make()->title('工单状态已更新')->success()->send();
                }),
        ];
    }
}
