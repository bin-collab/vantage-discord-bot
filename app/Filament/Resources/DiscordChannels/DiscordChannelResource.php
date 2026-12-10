<?php

namespace App\Filament\Resources\DiscordChannels;

use App\Enums\ChannelAccessMode;
use App\Filament\Resources\DiscordChannels\Pages\CreateDiscordChannel;
use App\Filament\Resources\DiscordChannels\Pages\EditDiscordChannel;
use App\Filament\Resources\DiscordChannels\Pages\ListDiscordChannels;
use App\Models\DiscordChannel;
use App\Models\DiscordServer;
use App\Models\PartnerLevel;
use App\Models\User;
use App\Services\Discord\DiscordSyncService;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Enums\FontWeight;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Throwable;
use UnitEnum;

class DiscordChannelResource extends Resource
{
    protected static ?string $model = DiscordChannel::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedHashtag;

    protected static string|UnitEnum|null $navigationGroup = '社群与频道管理';

    protected static ?string $navigationLabel = '频道与访问权限';

    protected static ?string $modelLabel = 'Discord 频道';

    protected static ?string $pluralModelLabel = 'Discord 频道';

    protected static ?int $navigationSort = 1;

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('频道信息（同步至 Discord 服务器）')
                    ->columns(2)
                    ->schema([
                        TextInput::make('name')
                            ->label('频道名称')
                            ->required()
                            ->maxLength(100),
                        Select::make('channel_type')
                            ->label('频道类型')
                            ->options([
                                'text' => '文字频道 (Text)',
                                'voice' => '语音频道 (Voice)',
                                'announcement' => '公告频道 (Announcement)',
                                'category' => '分类 (Category)',
                                'forum' => '论坛频道 (Forum)',
                            ])
                            ->default('text')
                            ->required()
                            ->disabledOn('edit')
                            ->dehydrated(fn (string $operation): bool => $operation === 'create')
                            ->live(),
                        Select::make('parent_id')
                            ->label('所属分类（可选）')
                            ->options(function (?DiscordChannel $record): array {
                                $serverId = $record?->server_id ?? DiscordServer::query()->where('is_active', true)->value('id');

                                return DiscordChannel::query()
                                    ->when($serverId !== null, fn ($query) => $query->where('server_id', $serverId))
                                    ->where('is_active', true)
                                    ->where('channel_type', 'category')
                                    ->orderBy('position')
                                    ->pluck('name', 'channel_id')
                                    ->all();
                            })
                            ->searchable()
                            ->nullable()
                            ->visible(fn ($get): bool => $get('channel_type') !== 'category'),
                        TextInput::make('channel_id')
                            ->label('Discord Channel ID')
                            ->disabled()
                            ->dehydrated(false)
                            ->visibleOn('edit'),
                        Textarea::make('topic')
                            ->label('频道简介 / 主题')
                            ->rows(2)
                            ->maxLength(1024)
                            ->columnSpanFull()
                            ->visible(fn ($get): bool => in_array($get('channel_type'), ['text', 'announcement', 'forum'], true)),
                    ]),
                Section::make('成员等级访问矩阵')
                    ->description('配置各等级合作伙伴对该频道的访问权限，保存后将推送至 Discord 频道权限覆盖规则。')
                    ->visibleOn('edit')
                    ->schema([
                        Repeater::make('accessRules')
                            ->label('等级权限规则')
                            ->relationship()
                            ->columns(2)
                            ->schema([
                                Select::make('partner_level_id')
                                    ->label('成员等级')
                                    ->options(fn (): array => PartnerLevel::query()->where('is_active', true)->orderBy('sort_order')->pluck('name', 'id')->all())
                                    ->required(),
                                Select::make('access_mode')
                                    ->label('访问权限')
                                    ->options(collect(ChannelAccessMode::cases())->mapWithKeys(
                                        fn (ChannelAccessMode $mode): array => [$mode->value => $mode->label()],
                                    ))
                                    ->required(),
                            ]),
                    ]),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with('parent'))
            ->defaultSort(function (Builder $query): Builder {
                return $query
                    ->orderByRaw("CASE WHEN discord_channels.channel_type = 'category' THEN discord_channels.position WHEN discord_channels.parent_id IS NOT NULL THEN COALESCE((SELECT p.position FROM discord_channels AS p WHERE p.channel_id = discord_channels.parent_id AND p.server_id = discord_channels.server_id LIMIT 1), 999999) ELSE -1 END ASC")
                    ->orderByRaw("CASE WHEN discord_channels.channel_type = 'category' THEN discord_channels.channel_id ELSE COALESCE(discord_channels.parent_id, '') END ASC")
                    ->orderByRaw("CASE WHEN discord_channels.channel_type = 'category' THEN 0 ELSE 1 END ASC")
                    ->orderBy('discord_channels.position');
            })
            ->defaultPaginationPageOption(50)
            ->columns([
                TextColumn::make('name')
                    ->label('频道名称')
                    ->formatStateUsing(function (string $state, DiscordChannel $record): string {
                        if ($record->channel_type === 'category') {
                            return "📁 {$state}";
                        }

                        $icon = match ($record->channel_type) {
                            'voice' => '🔊 ',
                            'announcement' => '📢 ',
                            'forum' => '💬 ',
                            default => '# ',
                        };

                        return filled($record->parent_id)
                            ? "　└─ {$icon}{$state}"
                            : "{$icon}{$state}";
                    })
                    ->weight(fn (DiscordChannel $record): FontWeight => $record->channel_type === 'category' ? FontWeight::Bold : FontWeight::Normal)
                    ->color(fn (DiscordChannel $record): ?string => $record->channel_type === 'category' ? 'warning' : null)
                    ->searchable(),
                TextColumn::make('parent.name')
                    ->label('所属分类')
                    ->badge()
                    ->color('gray')
                    ->placeholder(fn (DiscordChannel $record): string => $record->channel_type === 'category' ? '分类目录' : '未分类'),
                TextColumn::make('channel_id')
                    ->label('Channel ID')
                    ->copyable()
                    ->searchable(),
                TextColumn::make('channel_type')
                    ->label('类型')
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => match ($state) {
                        'category' => '分类',
                        'text' => '文字频道',
                        'announcement' => '公告频道',
                        'voice' => '语音频道',
                        'forum' => '论坛频道',
                        default => $state,
                    })
                    ->color(fn (string $state): string => match ($state) {
                        'category' => 'warning',
                        'voice' => 'success',
                        'announcement', 'forum' => 'primary',
                        default => 'info',
                    }),
                TextColumn::make('access_rules_count')
                    ->label('已配规则数')
                    ->counts('accessRules'),
                IconColumn::make('is_active')
                    ->label('存在')
                    ->boolean(),
                TextColumn::make('synced_at')
                    ->label('最后同步')
                    ->dateTime('Y-m-d H:i')
                    ->sortable(),
            ])
            ->filters([
                TernaryFilter::make('is_active')
                    ->label('存在状态')
                    ->placeholder('全部频道')
                    ->trueLabel('仅现存频道')
                    ->falseLabel('仅已失效频道')
                    ->default(true),
                SelectFilter::make('parent_id')
                    ->label('所属分类')
                    ->options(fn (): array => DiscordChannel::query()
                        ->where('is_active', true)
                        ->where('channel_type', 'category')
                        ->orderBy('position')
                        ->pluck('name', 'channel_id')
                        ->all())
                    ->searchable(),
                SelectFilter::make('channel_type')
                    ->label('频道类型')
                    ->options([
                        'category' => '分类 (Category)',
                        'text' => '文字频道',
                        'announcement' => '公告频道',
                        'voice' => '语音频道',
                        'forum' => '论坛频道',
                    ]),
            ])
            ->recordActions([
                Action::make('syncPermissions')
                    ->label('推送权限')
                    ->icon(Heroicon::OutlinedLockClosed)
                    ->visible(fn (DiscordChannel $record): bool => (auth()->user()?->can('update', $record) ?? false) && $record->accessRules()->exists())
                    ->action(function (DiscordChannel $record): void {
                        /** @var User|null $actor */
                        $actor = auth()->user();
                        try {
                            app(DiscordSyncService::class)->syncChannelPermissions($record, $actor);
                            Notification::make()->title('频道权限已推送至 Discord')->success()->send();
                        } catch (Throwable $exception) {
                            Notification::make()->title('推送失败')->body($exception->getMessage())->danger()->send();
                        }
                    }),
                EditAction::make(),
                static::configureDeleteAction(DeleteAction::make()),
            ]);
    }

    public static function configureDeleteAction(DeleteAction $action): DeleteAction
    {
        return $action
            ->requiresConfirmation()
            ->modalHeading('删除 Discord 频道')
            ->modalDescription('将同步从 Discord 服务器删除该频道并移除后台记录（若该频道已在 Discord 失效，则仅清理本地记录）。')
            ->using(function (DiscordChannel $record): bool {
                /** @var User|null $actor */
                $actor = auth()->user();
                try {
                    app(DiscordSyncService::class)->deleteDiscordChannel($record, $actor);

                    return true;
                } catch (Throwable $exception) {
                    Notification::make()
                        ->title('删除频道失败')
                        ->body($exception->getMessage())
                        ->danger()
                        ->send();

                    return false;
                }
            });
    }

    public static function getRelations(): array
    {
        return [];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListDiscordChannels::route('/'),
            'create' => CreateDiscordChannel::route('/create'),
            'edit' => EditDiscordChannel::route('/{record}/edit'),
        ];
    }
}
