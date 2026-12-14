<?php

namespace App\Filament\Resources\ModerationAllowlists;

use App\Enums\AdminNavigationGroup;
use App\Filament\Resources\ModerationAllowlists\Pages\CreateModerationAllowlist;
use App\Filament\Resources\ModerationAllowlists\Pages\EditModerationAllowlist;
use App\Filament\Resources\ModerationAllowlists\Pages\ListModerationAllowlists;
use App\Models\DiscordChannel;
use App\Models\DiscordRole;
use App\Models\DiscordServer;
use App\Models\ModerationAllowlist;
use App\Models\Partner;
use BackedEnum;
use Filament\Actions\DeleteAction;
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

class ModerationAllowlistResource extends Resource
{
    protected static ?string $model = ModerationAllowlist::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCheckCircle;

    protected static string|UnitEnum|null $navigationGroup = AdminNavigationGroup::Moderation;

    protected static ?int $navigationSort = 3;

    public static function getNavigationLabel(): string
    {
        return __('moderation.allowlist.nav_label');
    }

    public static function getModelLabel(): string
    {
        return __('moderation.allowlist.model_label');
    }

    public static function getPluralModelLabel(): string
    {
        return __('moderation.allowlist.plural_label');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make(__('moderation.allowlist.sections.entry'))
                    ->columns(2)
                    ->schema([
                        Select::make('allow_type')
                            ->label(__('moderation.allowlist.fields.allow_type'))
                            ->options([
                                'domain' => __('moderation.allowlist.types_full.domain'),
                                'discord_user' => __('moderation.allowlist.types_full.discord_user'),
                                'discord_role' => __('moderation.allowlist.types_full.discord_role'),
                                'channel' => __('moderation.allowlist.types_full.channel'),
                            ])
                            ->default('domain')
                            ->live()
                            ->afterStateUpdated(function (callable $set): void {
                                $set('value_text', null);
                                $set('value_ids', []);
                            })
                            ->required(),
                        TextInput::make('value_text')
                            ->label(__('moderation.allowlist.fields.domain_value'))
                            ->placeholder(__('moderation.allowlist.fields.domain_placeholder'))
                            ->visible(fn ($get): bool => ($get('allow_type') ?? 'domain') === 'domain')
                            ->required(fn ($get): bool => ($get('allow_type') ?? 'domain') === 'domain')
                            ->maxLength(255),
                        Select::make('value_ids')
                            ->label(__('moderation.allowlist.fields.value_ids'))
                            ->multiple()
                            ->searchable()
                            ->options(fn ($get): array => self::optionsForAllowType((string) ($get('allow_type') ?? '')))
                            ->visible(fn ($get): bool => in_array($get('allow_type'), ['discord_user', 'discord_role', 'channel'], true))
                            ->required(fn ($get): bool => in_array($get('allow_type'), ['discord_user', 'discord_role', 'channel'], true)),
                        Toggle::make('is_enabled')
                            ->label(__('moderation.allowlist.fields.is_enabled'))
                            ->default(true),
                        Textarea::make('notes')
                            ->label(__('moderation.allowlist.fields.notes'))
                            ->columnSpanFull()
                            ->rows(2),
                    ]),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('allow_type')
                    ->label(__('moderation.allowlist.fields.type_short'))
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => match ($state) {
                        'domain' => __('moderation.allowlist.types_short.domain'),
                        'discord_user' => __('moderation.allowlist.types_short.discord_user'),
                        'discord_role' => __('moderation.allowlist.types_short.discord_role'),
                        'channel' => __('moderation.allowlist.types_short.channel'),
                        default => $state,
                    }),
                TextColumn::make('value')
                    ->label(__('moderation.allowlist.fields.value'))
                    ->formatStateUsing(fn (string $state, ModerationAllowlist $record): string => self::formatAllowlistValue($record->allow_type, $state))
                    ->searchable(),
                TextColumn::make('notes')
                    ->label(__('moderation.allowlist.fields.notes'))
                    ->limit(40),
                IconColumn::make('is_enabled')
                    ->label(__('moderation.allowlist.fields.is_enabled'))
                    ->boolean(),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make(),
            ]);
    }

    /**
     * @return array<string, string>
     */
    public static function optionsForAllowType(string $allowType): array
    {
        $activeServerId = DiscordServer::query()->where('is_active', true)->value('id');

        return match ($allowType) {
            'discord_user' => Partner::query()
                ->when($activeServerId !== null, fn ($query) => $query->where('server_id', $activeServerId))
                ->whereNotNull('discord_user_id')
                ->orderBy('username')
                ->get()
                ->mapWithKeys(fn (Partner $partner): array => [
                    (string) $partner->discord_user_id => "{$partner->username} ({$partner->discord_user_id})",
                ])
                ->all(),
            'discord_role' => DiscordRole::query()
                ->when($activeServerId !== null, fn ($query) => $query->where('server_id', $activeServerId))
                ->where('is_active', true)
                ->orderByDesc('position')
                ->pluck('name', 'role_id')
                ->all(),
            'channel' => DiscordChannel::query()
                ->when($activeServerId !== null, fn ($query) => $query->where('server_id', $activeServerId))
                ->where('is_active', true)
                ->whereIn('channel_type', ['text', 'announcement', 'forum'])
                ->orderBy('position')
                ->orderBy('name')
                ->pluck('name', 'channel_id')
                ->map(fn (string $name): string => "#{$name}")
                ->all(),
            default => [],
        };
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function prepareFormDataForFill(array $data): array
    {
        $allowType = (string) ($data['allow_type'] ?? 'domain');
        $rawValue = (string) ($data['value'] ?? '');

        if ($allowType === 'domain') {
            $data['value_text'] = $rawValue;
            $data['value_ids'] = [];
        } else {
            $data['value_text'] = null;
            $data['value_ids'] = self::splitValues($rawValue);
        }

        return $data;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function normalizeFormDataForSave(array $data): array
    {
        $allowType = (string) ($data['allow_type'] ?? 'domain');

        if ($allowType === 'domain') {
            $items = self::splitValues((string) ($data['value_text'] ?? $data['value'] ?? ''));
            $data['value'] = implode(',', $items);
        } else {
            $selected = is_array($data['value_ids'] ?? null)
                ? array_values(array_unique(array_filter(array_map(static fn (mixed $v): string => trim((string) $v), $data['value_ids']))))
                : self::splitValues((string) ($data['value'] ?? ''));
            $data['value'] = implode(',', $selected);
        }

        unset($data['value_text'], $data['value_ids']);

        return $data;
    }

    /**
     * @return list<string>
     */
    public static function splitValues(string $raw): array
    {
        $parts = preg_split('/[\r\n,，]+/u', trim($raw)) ?: [];

        return array_values(array_unique(array_filter(array_map('trim', $parts))));
    }

    public static function formatAllowlistValue(string $allowType, string $rawValue): string
    {
        $values = self::splitValues($rawValue);
        if ($values === [] || $allowType === 'domain') {
            return implode(', ', $values);
        }

        $options = self::optionsForAllowType($allowType);

        return implode('、', array_map(
            static fn (string $id): string => $options[$id] ?? $id,
            $values,
        ));
    }

    public static function getRelations(): array
    {
        return [];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListModerationAllowlists::route('/'),
            'create' => CreateModerationAllowlist::route('/create'),
            'edit' => EditModerationAllowlist::route('/{record}/edit'),
        ];
    }
}
