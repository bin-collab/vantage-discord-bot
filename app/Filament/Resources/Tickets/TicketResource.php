<?php

namespace App\Filament\Resources\Tickets;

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

    protected static string|UnitEnum|null $navigationGroup = '工单管理';

    protected static ?string $navigationLabel = '工单列表';

    protected static ?string $modelLabel = '工单';

    protected static ?string $pluralModelLabel = '客服与合规工单';

    protected static ?int $navigationSort = 1;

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
                    ? "{$user->name}（已绑定 Discord）"
                    : "{$user->name}（仅后台）",
            ])
            ->all();
    }

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('创建内部 / 客服工单')
                    ->columns(2)
                    ->schema([
                        Select::make('category_id')
                            ->label('工单分类')
                            ->relationship('category', 'name')
                            ->required()
                            ->preload(),
                        Select::make('priority')
                            ->label('优先级')
                            ->options(collect(TicketPriority::cases())->mapWithKeys(
                                fn (TicketPriority $priority): array => [$priority->value => $priority->label()],
                            ))
                            ->default(TicketPriority::Normal->value)
                            ->required(),
                        TextInput::make('discord_user_id')
                            ->label('关联 Discord User ID (可选)')
                            ->maxLength(32),
                        TextInput::make('subject')
                            ->label('工单标题')
                            ->required()
                            ->maxLength(255),
                        Textarea::make('description')
                            ->label('问题描述')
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
                Section::make('工单概要')
                    ->columns(4)
                    ->schema([
                        TextEntry::make('ticket_number')
                            ->label('工单编号')
                            ->badge(),
                        TextEntry::make('category.name')
                            ->label('分类')
                            ->badge(),
                        TextEntry::make('status')
                            ->label('状态')
                            ->badge()
                            ->formatStateUsing(fn (TicketStatus $state): string => $state->label())
                            ->color(fn (TicketStatus $state): string => $state->color()),
                        TextEntry::make('priority')
                            ->label('优先级')
                            ->badge()
                            ->formatStateUsing(fn (TicketPriority $state): string => $state->label())
                            ->color(fn (TicketPriority $state): string => $state->color()),
                        TextEntry::make('discord_user_id')
                            ->label('Discord User ID')
                            ->placeholder('-'),
                        TextEntry::make('discord_channel_id')
                            ->label('所在 Discord 频道')
                            ->formatStateUsing(fn (?string $state): string => filled($state)
                                ? ('#'.(DiscordChannel::query()->where('channel_id', $state)->value('name') ?? $state))
                                : '-')
                            ->placeholder('-'),
                        TextEntry::make('assignee.name')
                            ->label('当前处理人')
                            ->placeholder('未分配'),
                        TextEntry::make('sla_due_at')
                            ->label('首次响应 SLA 截止')
                            ->dateTime('Y-m-d H:i')
                            ->placeholder('-'),
                        TextEntry::make('first_response_at')
                            ->label('首次人工回复')
                            ->dateTime('Y-m-d H:i')
                            ->placeholder('待回复'),
                        TextEntry::make('subject')
                            ->label('主题')
                            ->columnSpanFull(),
                    ]),
                Section::make('工单沟通记录（内部备注不会推送给伙伴）')
                    ->schema([
                        RepeatableEntry::make('messages')
                            ->label('')
                            ->schema([
                                TextEntry::make('sender_name')
                                    ->label('发送方'),
                                TextEntry::make('is_internal')
                                    ->label('类型')
                                    ->badge()
                                    ->formatStateUsing(fn (bool $state): string => $state ? '内部备注' : '对外消息')
                                    ->color(fn (bool $state): string => $state ? 'warning' : 'success'),
                                TextEntry::make('created_at')
                                    ->label('时间')
                                    ->dateTime('Y-m-d H:i:s'),
                                TextEntry::make('message')
                                    ->label('内容')
                                    ->columnSpanFull()
                                    ->prose(),
                            ])
                            ->columns(3),
                    ]),
                Section::make('指派与交接记录')
                    ->collapsible()
                    ->schema([
                        RepeatableEntry::make('assignments')
                            ->label('')
                            ->schema([
                                TextEntry::make('assignor.name')
                                    ->label('操作人')
                                    ->placeholder('系统'),
                                TextEntry::make('assignee.name')
                                    ->label('接收专员')
                                    ->placeholder('取消指派'),
                                TextEntry::make('created_at')
                                    ->label('指派时间')
                                    ->dateTime('Y-m-d H:i:s'),
                                TextEntry::make('notes')
                                    ->label('交接说明')
                                    ->placeholder('无说明')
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
                    ->label('工单编号')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('subject')
                    ->label('主题')
                    ->limit(40)
                    ->searchable(),
                TextColumn::make('category.name')
                    ->label('分类')
                    ->badge(),
                TextColumn::make('priority')
                    ->label('优先级')
                    ->badge()
                    ->formatStateUsing(fn (TicketPriority $state): string => $state->label())
                    ->color(fn (TicketPriority $state): string => $state->color()),
                TextColumn::make('status')
                    ->label('状态')
                    ->badge()
                    ->formatStateUsing(fn (TicketStatus $state): string => $state->label())
                    ->color(fn (TicketStatus $state): string => $state->color()),
                TextColumn::make('assignee.name')
                    ->label('负责人')
                    ->placeholder('未分配'),
                TextColumn::make('created_at')
                    ->label('创建时间')
                    ->dateTime('Y-m-d H:i')
                    ->sortable(),
            ])
            ->filters([
                Filter::make('assigned_to_me')
                    ->label('指派给我的工单')
                    ->query(fn (Builder $query): Builder => $query->where('assigned_to', auth()->id())),
                Filter::make('unassigned')
                    ->label('待认领（未分配）')
                    ->query(fn (Builder $query): Builder => $query->whereNull('assigned_to')),
                SelectFilter::make('assigned_to')
                    ->label('负责人')
                    ->relationship('assignee', 'name'),
                SelectFilter::make('status')
                    ->label('状态')
                    ->options(collect(TicketStatus::cases())->mapWithKeys(
                        fn (TicketStatus $status): array => [$status->value => $status->label()],
                    )),
                SelectFilter::make('category_id')
                    ->label('分类')
                    ->relationship('category', 'name'),
            ])
            ->recordActions([
                Action::make('claim')
                    ->label('认领')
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
                        app(TicketService::class)->assignTicket($record, $actor, $actor, '专员主动认领工单');
                        Notification::make()->title("已认领工单 {$record->ticket_number}")->success()->send();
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
