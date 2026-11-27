<?php

namespace App\Filament\Resources\DiscordChannels;

use App\Enums\ChannelAccessMode;
use App\Filament\Resources\DiscordChannels\Pages\EditDiscordChannel;
use App\Filament\Resources\DiscordChannels\Pages\ListDiscordChannels;
use App\Models\DiscordChannel;
use App\Models\PartnerLevel;
use App\Models\User;
use App\Services\Discord\DiscordSyncService;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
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

    public static function canCreate(): bool
    {
        return false;
    }

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('频道信息')
                    ->columns(3)
                    ->schema([
                        TextInput::make('name')
                            ->label('频道名称')
                            ->disabled(),
                        TextInput::make('channel_id')
                            ->label('频道 ID')
                            ->disabled(),
                        TextInput::make('channel_type')
                            ->label('频道类型')
                            ->disabled(),
                    ]),
                Section::make('合作伙伴等级访问矩阵')
                    ->description('配置各等级合作伙伴对该频道的访问权限，保存后将推送至 Discord 频道权限覆盖规则。')
                    ->schema([
                        Repeater::make('accessRules')
                            ->label('等级权限规则')
                            ->relationship()
                            ->columns(2)
                            ->schema([
                                Select::make('partner_level_id')
                                    ->label('合作伙伴等级')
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
            ->defaultSort('position')
            ->columns([
                TextColumn::make('name')
                    ->label('频道名称')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('channel_id')
                    ->label('Channel ID')
                    ->copyable()
                    ->searchable(),
                TextColumn::make('channel_type')
                    ->label('类型')
                    ->badge(),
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
            ]);
    }

    public static function getRelations(): array
    {
        return [];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListDiscordChannels::route('/'),
            'edit' => EditDiscordChannel::route('/{record}/edit'),
        ];
    }
}
