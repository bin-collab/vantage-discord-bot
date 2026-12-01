<?php

namespace App\Filament\Resources\TicketCategories;

use App\Enums\TicketPriority;
use App\Filament\Resources\TicketCategories\Pages\CreateTicketCategory;
use App\Filament\Resources\TicketCategories\Pages\EditTicketCategory;
use App\Filament\Resources\TicketCategories\Pages\ListTicketCategories;
use App\Models\DiscordChannel;
use App\Models\DiscordServer;
use App\Models\TicketCategory;
use App\Models\User;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use UnitEnum;

class TicketCategoryResource extends Resource
{
    protected static ?string $model = TicketCategory::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedSquares2x2;

    protected static string|UnitEnum|null $navigationGroup = '工单管理';

    protected static ?string $navigationLabel = '分类与 SLA';

    protected static ?string $modelLabel = '工单分类';

    protected static ?string $pluralModelLabel = '工单分类与 SLA';

    protected static ?int $navigationSort = 2;

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('分类与 SLA 配置')
                    ->columns(2)
                    ->schema([
                        TextInput::make('name')
                            ->label('分类名称')
                            ->required()
                            ->maxLength(255),
                        TextInput::make('code')
                            ->label('分类代码')
                            ->required()
                            ->unique(ignoreRecord: true)
                            ->maxLength(64),
                        Select::make('default_priority')
                            ->label('默认优先级')
                            ->options(collect(TicketPriority::cases())->mapWithKeys(
                                fn (TicketPriority $priority): array => [$priority->value => $priority->label()],
                            ))
                            ->required(),
                        TextInput::make('sla_first_response_minutes')
                            ->label('首次响应 SLA (分钟)')
                            ->numeric()
                            ->default(120)
                            ->required(),
                        Select::make('default_channel_id')
                            ->label('默认分配 Discord 频道（可选）')
                            ->helperText('新工单创建时将自动在该频道创建私有线程；留空则使用发起工单时的当前频道。')
                            ->options(function (): array {
                                $activeServerId = DiscordServer::query()->where('is_active', true)->value('id');

                                return DiscordChannel::query()
                                    ->when($activeServerId !== null, fn ($query) => $query->where('server_id', $activeServerId))
                                    ->where('is_active', true)
                                    ->whereIn('channel_type', ['text', 'announcement'])
                                    ->orderBy('position')
                                    ->orderBy('name')
                                    ->pluck('name', 'channel_id')
                                    ->map(fn (string $name): string => "#{$name}")
                                    ->all();
                            })
                            ->dehydrateStateUsing(fn (mixed $state): ?string => filled($state) ? (string) $state : null)
                            ->searchable()
                            ->nullable(),
                        Select::make('default_assignee_id')
                            ->label('默认分配专员（可选）')
                            ->helperText('新工单创建时将自动指派给该专员，并在 Discord 私有线程中拉入并 @ 通知。')
                            ->options(function ($get): array {
                                $requiredPermission = (bool) $get('is_compliance_only')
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
                        Toggle::make('is_compliance_only')
                            ->label('仅限合规团队访问')
                            ->helperText('启用后，该分类工单仅限拥有合规权限的员工查看处理。')
                            ->live()
                            ->afterStateUpdated(function (bool $state, callable $get, callable $set): void {
                                $assigneeId = $get('default_assignee_id');
                                if (! filled($assigneeId)) {
                                    return;
                                }

                                $assignee = User::query()
                                    ->with('roles.permissions:id,slug')
                                    ->find($assigneeId);
                                $requiredPermission = $state ? 'compliance.manage' : 'tickets.manage';

                                if ($assignee === null || ! $assignee->hasPermission($requiredPermission)) {
                                    $set('default_assignee_id', null);
                                }
                            }),
                        Toggle::make('is_active')
                            ->label('启用')
                            ->default(true),
                        Textarea::make('description')
                            ->label('说明')
                            ->columnSpanFull()
                            ->rows(2),
                    ]),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')
                    ->label('分类名称')
                    ->searchable(),
                TextColumn::make('code')
                    ->label('代码')
                    ->badge(),
                TextColumn::make('default_priority')
                    ->label('默认优先级')
                    ->badge()
                    ->formatStateUsing(fn (TicketPriority $state): string => $state->label())
                    ->color(fn (TicketPriority $state): string => $state->color()),
                TextColumn::make('sla_first_response_minutes')
                    ->label('SLA (分钟)')
                    ->sortable(),
                TextColumn::make('defaultChannel.name')
                    ->label('默认频道')
                    ->formatStateUsing(fn (?string $state): string => filled($state) ? "#{$state}" : '-')
                    ->placeholder('-'),
                TextColumn::make('defaultAssignee.name')
                    ->label('默认专员')
                    ->placeholder('未设置'),
                IconColumn::make('is_compliance_only')
                    ->label('合规隔离')
                    ->boolean(),
                IconColumn::make('is_active')
                    ->label('启用')
                    ->boolean(),
            ])
            ->recordActions([
                EditAction::make(),
            ]);
    }

    public static function getRelations(): array
    {
        return [];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListTicketCategories::route('/'),
            'create' => CreateTicketCategory::route('/create'),
            'edit' => EditTicketCategory::route('/{record}/edit'),
        ];
    }
}
