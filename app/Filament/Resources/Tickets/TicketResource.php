<?php

namespace App\Filament\Resources\Tickets;

use App\Enums\AdminNavigationGroup;
use App\Enums\StaffRole;
use App\Enums\TicketPriority;
use App\Enums\TicketStatus;
use App\Filament\Resources\Tickets\Pages\CreateTicket;
use App\Filament\Resources\Tickets\Pages\ListTickets;
use App\Filament\Resources\Tickets\Pages\ViewTicket;
use App\Models\DiscordChannel;
use App\Models\Ticket;
use App\Models\User;
use App\Services\Ticket\TicketService;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

class TicketResource extends Resource
{
    protected static ?string $model = Ticket::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedTicket;

    protected static string|UnitEnum|null $navigationGroup = AdminNavigationGroup::Tickets;

    protected static ?int $navigationSort = 1;

    public static function getNavigationLabel(): string
    {
        return __('tickets.ticket.nav_label');
    }

    public static function getModelLabel(): string
    {
        return __('tickets.ticket.model_label');
    }

    public static function getPluralModelLabel(): string
    {
        return __('tickets.ticket.plural_label');
    }

    public static function getEloquentQuery(): Builder
    {
        $query = parent::getEloquentQuery();
        $user = auth()->user();

        if (! ($user instanceof User && ($user->hasPermission('compliance.view') || $user->hasPermission('compliance.manage')))) {
            $query->whereHas('category', fn (Builder $q): Builder => $q->where('is_compliance_only', false));
        }

        return $query;
    }

    /**
     * Build selectable staff options for ticket assignment, excluding Owner users.
     *
     * @return array<int, string>
     */
    public static function assignableStaffOptions(bool $isComplianceOnly): array
    {
        $requiredPermission = $isComplianceOnly
            ? 'compliance.manage'
            : 'tickets.manage';

        return User::query()
            ->where('is_active', true)
            ->whereDoesntHave('roles', fn (Builder $query): Builder => $query->where('slug', StaffRole::Owner->value))
            ->with('roles.permissions:id,slug')
            ->orderBy('name')
            ->get()
            ->filter(fn (User $user): bool => $user->hasPermission($requiredPermission))
            ->mapWithKeys(fn (User $user): array => [
                $user->getKey() => filled($user->discord_user_id)
                    ? $user->name.__('tickets.ticket.staff_suffix_discord')
                    : $user->name.__('tickets.ticket.staff_suffix_admin_only'),
            ])
            ->all();
    }

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make(__('tickets.ticket.sections.create'))
                    ->columns(2)
                    ->schema([
                        Select::make('category_id')
                            ->label(__('tickets.ticket.fields.category'))
                            ->relationship('category', 'name')
                            ->required()
                            ->preload(),
                        Select::make('priority')
                            ->label(__('tickets.ticket.fields.priority'))
                            ->options(collect(TicketPriority::cases())->mapWithKeys(
                                fn (TicketPriority $priority): array => [$priority->value => $priority->label()],
                            ))
                            ->default(TicketPriority::Normal->value)
                            ->required(),
                        TextInput::make('discord_user_id')
                            ->label(__('tickets.ticket.fields.discord_user_id_optional'))
                            ->maxLength(32),
                        TextInput::make('subject')
                            ->label(__('tickets.ticket.fields.subject'))
                            ->required()
                            ->maxLength(255),
                        Textarea::make('description')
                            ->label(__('tickets.ticket.fields.description'))
                            ->required()
                            ->columnSpanFull()
                            ->rows(4),
                    ]),
            ]);
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make(__('tickets.ticket.sections.summary'))
                    ->columns(4)
                    ->schema([
                        TextEntry::make('ticket_number')
                            ->label(__('tickets.ticket.fields.ticket_number'))
                            ->badge(),
                        TextEntry::make('category.name')
                            ->label(__('tickets.ticket.fields.category_short'))
                            ->badge(),
                        TextEntry::make('status')
                            ->label(__('tickets.ticket.fields.status'))
                            ->badge()
                            ->formatStateUsing(fn (TicketStatus $state): string => $state->label())
                            ->color(fn (TicketStatus $state): string => $state->color()),
                        TextEntry::make('priority')
                            ->label(__('tickets.ticket.fields.priority'))
                            ->badge()
                            ->formatStateUsing(fn (TicketPriority $state): string => $state->label())
                            ->color(fn (TicketPriority $state): string => $state->color()),
                        TextEntry::make('discord_user_id')
                            ->label(__('tickets.ticket.fields.discord_user_id'))
                            ->placeholder('-'),
                        TextEntry::make('discord_channel_id')
                            ->label(__('tickets.ticket.fields.discord_channel'))
                            ->formatStateUsing(fn (?string $state): string => filled($state)
                                ? ('#'.(DiscordChannel::query()->where('channel_id', $state)->value('name') ?? $state))
                                : '-')
                            ->placeholder('-'),
                        TextEntry::make('assignee.name')
                            ->label(__('tickets.ticket.fields.assignee'))
                            ->placeholder(__('tickets.ticket.fields.unassigned')),
                        TextEntry::make('sla_due_at')
                            ->label(__('tickets.ticket.fields.sla_due_at'))
                            ->dateTime('Y-m-d H:i')
                            ->placeholder('-'),
                        TextEntry::make('first_response_at')
                            ->label(__('tickets.ticket.fields.first_response_at'))
                            ->dateTime('Y-m-d H:i')
                            ->placeholder(__('tickets.ticket.fields.pending_reply')),
                        TextEntry::make('subject')
                            ->label(__('tickets.ticket.fields.subject_short'))
                            ->columnSpanFull(),
                    ]),
                Section::make(__('tickets.ticket.sections.messages'))
                    ->schema([
                        RepeatableEntry::make('messages')
                            ->label('')
                            ->schema([
                                TextEntry::make('sender_name')
                                    ->label(__('tickets.ticket.fields.sender_name')),
                                TextEntry::make('is_internal')
                                    ->label(__('tickets.ticket.fields.message_type'))
                                    ->badge()
                                    ->formatStateUsing(fn (bool $state): string => $state
                                        ? __('tickets.ticket.fields.internal_note')
                                        : __('tickets.ticket.fields.external_message'))
                                    ->color(fn (bool $state): string => $state ? 'warning' : 'success'),
                                TextEntry::make('created_at')
                                    ->label(__('tickets.ticket.fields.time'))
                                    ->dateTime('Y-m-d H:i:s'),
                                TextEntry::make('message')
                                    ->label(__('tickets.ticket.fields.content'))
                                    ->columnSpanFull()
                                    ->prose(),
                            ])
                            ->columns(3),
                    ]),
                Section::make(__('tickets.ticket.sections.assignments'))
                    ->collapsible()
                    ->schema([
                        RepeatableEntry::make('assignments')
                            ->label('')
                            ->schema([
                                TextEntry::make('assignor.name')
                                    ->label(__('tickets.ticket.fields.assignor'))
                                    ->placeholder(__('tickets.ticket.fields.system')),
                                TextEntry::make('assignee.name')
                                    ->label(__('tickets.ticket.fields.receiver'))
                                    ->placeholder(__('tickets.ticket.fields.unassign')),
                                TextEntry::make('created_at')
                                    ->label(__('tickets.ticket.fields.assigned_at'))
                                    ->dateTime('Y-m-d H:i:s'),
                                TextEntry::make('notes')
                                    ->label(__('tickets.ticket.fields.handover_notes'))
                                    ->placeholder(__('tickets.ticket.fields.no_notes'))
                                    ->columnSpanFull(),
                            ])
                            ->columns(3),
                    ]),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('ticket_number')
                    ->label(__('tickets.ticket.fields.ticket_number'))
                    ->searchable()
                    ->sortable(),
                TextColumn::make('subject')
                    ->label(__('tickets.ticket.fields.subject_short'))
                    ->limit(40)
                    ->searchable(),
                TextColumn::make('category.name')
                    ->label(__('tickets.ticket.fields.category_short'))
                    ->badge(),
                TextColumn::make('priority')
                    ->label(__('tickets.ticket.fields.priority'))
                    ->badge()
                    ->formatStateUsing(fn (TicketPriority $state): string => $state->label())
                    ->color(fn (TicketPriority $state): string => $state->color()),
                TextColumn::make('status')
                    ->label(__('tickets.ticket.fields.status'))
                    ->badge()
                    ->formatStateUsing(fn (TicketStatus $state): string => $state->label())
                    ->color(fn (TicketStatus $state): string => $state->color()),
                TextColumn::make('assignee.name')
                    ->label(__('tickets.ticket.fields.assignee_short'))
                    ->placeholder(__('tickets.ticket.fields.unassigned')),
                TextColumn::make('created_at')
                    ->label(__('tickets.ticket.fields.created_at'))
                    ->dateTime('Y-m-d H:i')
                    ->sortable(),
            ])
            ->filters([
                Filter::make('assigned_to_me')
                    ->label(__('tickets.ticket.filters.assigned_to_me'))
                    ->query(fn (Builder $query): Builder => $query->where('assigned_to', auth()->id())),
                Filter::make('unassigned')
                    ->label(__('tickets.ticket.filters.unassigned'))
                    ->query(fn (Builder $query): Builder => $query->whereNull('assigned_to')),
                SelectFilter::make('assigned_to')
                    ->label(__('tickets.ticket.fields.assignee_short'))
                    ->relationship('assignee', 'name'),
                SelectFilter::make('status')
                    ->label(__('tickets.ticket.fields.status'))
                    ->options(collect(TicketStatus::cases())->mapWithKeys(
                        fn (TicketStatus $status): array => [$status->value => $status->label()],
                    )),
                SelectFilter::make('category_id')
                    ->label(__('tickets.ticket.fields.category_short'))
                    ->relationship('category', 'name'),
            ])
            ->recordActions([
                Action::make('claim')
                    ->label(__('tickets.ticket.actions.claim'))
                    ->icon(Heroicon::OutlinedHandRaised)
                    ->color('info')
                    ->visible(function (Ticket $record): bool {
                        $user = auth()->user();

                        return $record->assigned_to === null
                            && $user instanceof User
                            && $user->can('update', $record);
                    })
                    ->action(function (Ticket $record): void {
                        /** @var User $actor */
                        $actor = auth()->user();
                        app(TicketService::class)->assignTicket($record, $actor, $actor, __('tickets.ticket.actions.claim_note'));
                        Notification::make()->title(__('tickets.ticket.notifications.claimed', ['number' => $record->ticket_number]))->success()->send();
                    }),
                ViewAction::make(),
            ]);
    }

    public static function getRelations(): array
    {
        return [];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListTickets::route('/'),
            'create' => CreateTicket::route('/create'),
            'view' => ViewTicket::route('/{record}'),
        ];
    }
}
