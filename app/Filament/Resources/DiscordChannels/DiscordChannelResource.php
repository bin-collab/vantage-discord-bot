<?php

namespace App\Filament\Resources\DiscordChannels;

use App\Enums\AdminNavigationGroup;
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

    protected static string|UnitEnum|null $navigationGroup = AdminNavigationGroup::Community;

    protected static ?int $navigationSort = 1;

    public static function getNavigationLabel(): string
    {
        return __('community.channel.nav_label');
    }

    public static function getModelLabel(): string
    {
        return __('community.channel.model_label');
    }

    public static function getPluralModelLabel(): string
    {
        return __('community.channel.plural_label');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make(__('community.channel.sections.info'))
                    ->columns(2)
                    ->schema([
                        TextInput::make('name')
                            ->label(__('community.channel.fields.name'))
                            ->required()
                            ->maxLength(100),
                        Select::make('channel_type')
                            ->label(__('community.channel.fields.channel_type'))
                            ->options([
                                'text' => __('community.channel.types.text_full'),
                                'voice' => __('community.channel.types.voice_full'),
                                'announcement' => __('community.channel.types.announcement_full'),
                                'category' => __('community.channel.types.category_full'),
                                'forum' => __('community.channel.types.forum_full'),
                            ])
                            ->default('text')
                            ->required()
                            ->disabledOn('edit')
                            ->dehydrated(fn (string $operation): bool => $operation === 'create')
                            ->live(),
                        Select::make('parent_id')
                            ->label(__('community.channel.fields.parent_id_optional'))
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
                            ->label(__('community.channel.fields.channel_id'))
                            ->disabled()
                            ->dehydrated(false)
                            ->visibleOn('edit'),
                        Textarea::make('topic')
                            ->label(__('community.channel.fields.topic'))
                            ->rows(2)
                            ->maxLength(1024)
                            ->columnSpanFull()
                            ->visible(fn ($get): bool => in_array($get('channel_type'), ['text', 'announcement', 'forum'], true)),
                    ]),
                Section::make(__('community.channel.sections.access_matrix'))
                    ->description(__('community.channel.sections.access_matrix_desc'))
                    ->visibleOn('edit')
                    ->schema([
                        Repeater::make('accessRules')
                            ->label(__('community.channel.fields.access_rules'))
                            ->relationship()
                            ->columns(2)
                            ->schema([
                                Select::make('partner_level_id')
                                    ->label(__('community.channel.fields.member_level'))
                                    ->options(fn (): array => PartnerLevel::query()->where('is_active', true)->orderBy('sort_order')->pluck('name', 'id')->all())
                                    ->required(),
                                Select::make('access_mode')
                                    ->label(__('community.channel.fields.access_mode'))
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
                    ->label(__('community.channel.fields.name'))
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
                    ->label(__('community.channel.fields.parent'))
                    ->badge()
                    ->color('gray')
                    ->placeholder(fn (DiscordChannel $record): string => $record->channel_type === 'category'
                        ? __('community.channel.fields.category_root')
                        : __('community.channel.fields.uncategorized')),
                TextColumn::make('channel_id')
                    ->label(__('community.channel.fields.channel_id_short'))
                    ->copyable()
                    ->searchable(),
                TextColumn::make('channel_type')
                    ->label(__('community.channel.fields.type_short'))
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => match ($state) {
                        'category' => __('community.channel.types.category'),
                        'text' => __('community.channel.types.text'),
                        'announcement' => __('community.channel.types.announcement'),
                        'voice' => __('community.channel.types.voice'),
                        'forum' => __('community.channel.types.forum'),
                        default => $state,
                    })
                    ->color(fn (string $state): string => match ($state) {
                        'category' => 'warning',
                        'voice' => 'success',
                        'announcement', 'forum' => 'primary',
                        default => 'info',
                    }),
                TextColumn::make('access_rules_count')
                    ->label(__('community.channel.fields.access_rules_count'))
                    ->counts('accessRules'),
                IconColumn::make('is_active')
                    ->label(__('community.channel.fields.is_active'))
                    ->boolean(),
                TextColumn::make('synced_at')
                    ->label(__('community.channel.fields.synced_at'))
                    ->dateTime('Y-m-d H:i')
                    ->sortable(),
            ])
            ->filters([
                TernaryFilter::make('is_active')
                    ->label(__('community.channel.fields.active_filter'))
                    ->placeholder(__('community.channel.fields.active_all'))
                    ->trueLabel(__('community.channel.fields.active_true'))
                    ->falseLabel(__('community.channel.fields.active_false'))
                    ->default(true),
                SelectFilter::make('parent_id')
                    ->label(__('community.channel.fields.parent'))
                    ->options(fn (): array => DiscordChannel::query()
                        ->where('is_active', true)
                        ->where('channel_type', 'category')
                        ->orderBy('position')
                        ->pluck('name', 'channel_id')
                        ->all())
                    ->searchable(),
                SelectFilter::make('channel_type')
                    ->label(__('community.channel.fields.channel_type'))
                    ->options([
                        'category' => __('community.channel.types.category_full'),
                        'text' => __('community.channel.types.text'),
                        'announcement' => __('community.channel.types.announcement'),
                        'voice' => __('community.channel.types.voice'),
                        'forum' => __('community.channel.types.forum'),
                    ]),
            ])
            ->recordActions([
                Action::make('syncPermissions')
                    ->label(__('community.channel.actions.push_permissions'))
                    ->icon(Heroicon::OutlinedLockClosed)
                    ->visible(fn (DiscordChannel $record): bool => (auth()->user()?->can('update', $record) ?? false) && $record->accessRules()->exists())
                    ->action(function (DiscordChannel $record): void {
                        /** @var User|null $actor */
                        $actor = auth()->user();
                        try {
                            app(DiscordSyncService::class)->syncChannelPermissions($record, $actor);
                            Notification::make()->title(__('community.channel.notifications.permissions_pushed'))->success()->send();
                        } catch (Throwable $exception) {
                            Notification::make()->title(__('community.channel.notifications.push_failed'))->body($exception->getMessage())->danger()->send();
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
            ->modalHeading(__('community.channel.actions.delete_heading'))
            ->modalDescription(__('community.channel.actions.delete_description'))
            ->using(function (DiscordChannel $record): bool {
                /** @var User|null $actor */
                $actor = auth()->user();
                try {
                    app(DiscordSyncService::class)->deleteDiscordChannel($record, $actor);

                    return true;
                } catch (Throwable $exception) {
                    Notification::make()
                        ->title(__('community.channel.notifications.delete_failed'))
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
