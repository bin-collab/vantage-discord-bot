<?php

namespace App\Filament\Resources\ModerationRules;

use App\Enums\AdminNavigationGroup;
use App\Enums\ModerationRiskLevel;
use App\Enums\ModerationRuleType as ModerationRuleTypeEnum;
use App\Filament\Resources\ModerationRules\Pages\CreateModerationRule;
use App\Filament\Resources\ModerationRules\Pages\EditModerationRule;
use App\Filament\Resources\ModerationRules\Pages\ListModerationRules;
use App\Filament\Resources\ModerationRules\RelationManagers\KeywordsRelationManager;
use App\Models\DiscordChannel;
use App\Models\DiscordServer;
use App\Models\ModerationKeyword;
use App\Models\ModerationRule;
use App\Models\ModerationRuleType;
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

class ModerationRuleResource extends Resource
{
    protected static ?string $model = ModerationRule::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedShieldExclamation;

    protected static string|UnitEnum|null $navigationGroup = AdminNavigationGroup::Moderation;

    protected static ?int $navigationSort = 1;

    public static function getNavigationLabel(): string
    {
        return __('moderation.rule.nav_label');
    }

    public static function getModelLabel(): string
    {
        return __('moderation.rule.model_label');
    }

    public static function getPluralModelLabel(): string
    {
        return __('moderation.rule.plural_label');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make(__('moderation.rule.sections.basic'))
                    ->columns(2)
                    ->schema([
                        TextInput::make('name')
                            ->label(__('moderation.rule.fields.name'))
                            ->required()
                            ->maxLength(255),
                        Select::make('rule_type')
                            ->label(__('moderation.rule.fields.rule_type'))
                            ->options(fn (): array => ModerationRuleType::query()
                                ->where('is_active', true)
                                ->orderBy('id')
                                ->pluck('name', 'code')
                                ->all())
                            ->searchable()
                            ->required(),
                        Select::make('risk_level')
                            ->label(__('moderation.rule.fields.risk_level'))
                            ->options(collect(ModerationRiskLevel::cases())->mapWithKeys(
                                fn (ModerationRiskLevel $level): array => [$level->value => $level->label()],
                            ))
                            ->required(),
                        TextInput::make('priority')
                            ->label(__('moderation.rule.fields.priority_full'))
                            ->numeric()
                            ->default(100)
                            ->required(),
                        Toggle::make('is_enabled')
                            ->label(__('moderation.rule.fields.is_enabled'))
                            ->default(true),
                        Select::make('conditions_json.scope_type')
                            ->label(__('moderation.rule.fields.scope_type'))
                            ->options([
                                'global' => __('moderation.rule.fields.scope_global'),
                                'channels' => __('moderation.rule.fields.scope_channels'),
                            ])
                            ->default('global')
                            ->live()
                            ->afterStateUpdated(function (?string $state, callable $set): void {
                                if ($state !== 'channels') {
                                    $set('conditions_json.channel_ids', []);
                                }
                            })
                            ->required(),
                        Select::make('conditions_json.channel_ids')
                            ->label(__('moderation.rule.fields.scope_channel_ids'))
                            ->helperText(__('moderation.rule.fields.scope_channel_ids_help'))
                            ->multiple()
                            ->searchable()
                            ->options(fn (): array => self::selectableChannelOptions())
                            ->visible(fn ($get): bool => ($get('conditions_json.scope_type') ?? 'global') === 'channels')
                            ->required(fn ($get): bool => ($get('conditions_json.scope_type') ?? 'global') === 'channels')
                            ->columnSpanFull(),
                        Textarea::make('description')
                            ->label(__('moderation.rule.fields.description'))
                            ->columnSpanFull()
                            ->rows(2),
                    ]),
                Section::make(__('moderation.rule.sections.actions'))
                    ->columns(2)
                    ->schema([
                        Toggle::make('actions_json.delete_message')
                            ->label(__('moderation.rule.fields.delete_message'))
                            ->default(true),
                        Toggle::make('actions_json.warn_user')
                            ->label(__('moderation.rule.fields.warn_user'))
                            ->default(true),
                        TextInput::make('actions_json.timeout_minutes')
                            ->label(__('moderation.rule.fields.timeout_minutes'))
                            ->numeric()
                            ->default(15)
                            ->minValue(0),
                        Toggle::make('actions_json.notify_compliance')
                            ->label(__('moderation.rule.fields.notify_compliance'))
                            ->default(false),
                        Toggle::make('actions_json.kick_user')
                            ->label(__('moderation.rule.fields.kick_user'))
                            ->helperText(__('moderation.rule.fields.kick_user_help'))
                            ->default(false),
                    ]),
                Section::make(__('moderation.rule.sections.bulk_keywords'))
                    ->description(__('moderation.rule.sections.bulk_keywords_desc'))
                    ->columns(2)
                    ->schema([
                        Textarea::make('bulk_keywords')
                            ->label(__('moderation.rule.fields.bulk_keywords'))
                            ->rows(3)
                            ->placeholder(__('moderation.rule.fields.bulk_keywords_placeholder'))
                            ->columnSpanFull()
                            ->dehydrated(false),
                        Select::make('bulk_match_type')
                            ->label(__('moderation.rule.fields.bulk_match_type'))
                            ->options([
                                'contains' => __('moderation.rule.match_types.contains'),
                                'domain' => __('moderation.rule.match_types.domain'),
                                'exact' => __('moderation.rule.match_types.exact'),
                                'regex' => __('moderation.rule.match_types.regex'),
                            ])
                            ->default('contains')
                            ->dehydrated(false),
                        Textarea::make('bulk_warning_message')
                            ->label(__('moderation.rule.fields.bulk_warning_message'))
                            ->rows(2)
                            ->placeholder(__('moderation.rule.fields.bulk_warning_placeholder'))
                            ->dehydrated(false),
                    ]),
                Section::make(__('moderation.rule.sections.spam_flood'))
                    ->columns(2)
                    ->schema([
                        Toggle::make('conditions_json.spam_flood_enabled')
                            ->label(__('moderation.rule.fields.spam_flood_enabled'))
                            ->helperText(__('moderation.rule.fields.spam_flood_help'))
                            ->default(false)
                            ->live()
                            ->columnSpanFull(),
                        TextInput::make('conditions_json.max_messages_per_window')
                            ->label(__('moderation.rule.fields.max_messages_per_window'))
                            ->numeric()
                            ->default(5)
                            ->visible(fn ($get): bool => (bool) $get('conditions_json.spam_flood_enabled')),
                        TextInput::make('conditions_json.window_seconds')
                            ->label(__('moderation.rule.fields.window_seconds'))
                            ->numeric()
                            ->default(15)
                            ->visible(fn ($get): bool => (bool) $get('conditions_json.spam_flood_enabled')),
                        TextInput::make('conditions_json.max_duplicate_messages')
                            ->label(__('moderation.rule.fields.max_duplicate_messages'))
                            ->numeric()
                            ->default(3)
                            ->visible(fn ($get): bool => (bool) $get('conditions_json.spam_flood_enabled')),
                        TextInput::make('conditions_json.duplicate_window_seconds')
                            ->label(__('moderation.rule.fields.duplicate_window_seconds'))
                            ->numeric()
                            ->default(60)
                            ->visible(fn ($get): bool => (bool) $get('conditions_json.spam_flood_enabled')),
                    ]),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with('ruleTypeRecord'))
            ->defaultSort('priority')
            ->columns([
                TextColumn::make('priority')
                    ->label(__('moderation.rule.fields.priority'))
                    ->sortable(),
                TextColumn::make('name')
                    ->label(__('moderation.rule.fields.name'))
                    ->searchable()
                    ->sortable(),
                TextColumn::make('rule_type')
                    ->label(__('moderation.rule.fields.type_short'))
                    ->badge()
                    ->formatStateUsing(fn (string $state, ModerationRule $record): string => $record->ruleTypeRecord?->name
                        ?? ModerationRuleTypeEnum::tryFrom($state)?->label()
                        ?? $state)
                    ->color(fn (string $state, ModerationRule $record): string => $record->ruleTypeRecord?->color
                        ?? ModerationRuleTypeEnum::tryFrom($state)?->color()
                        ?? 'gray'),
                TextColumn::make('risk_level')
                    ->label(__('moderation.rule.fields.risk_level'))
                    ->badge()
                    ->formatStateUsing(fn (ModerationRiskLevel $state): string => $state->label())
                    ->color(fn (ModerationRiskLevel $state): string => $state->color()),
                TextColumn::make('scope_display')
                    ->label(__('moderation.rule.fields.scope_type'))
                    ->badge()
                    ->state(fn (ModerationRule $record): string => self::formatScopeLabel($record))
                    ->color(fn (ModerationRule $record): string => self::isChannelScoped($record) ? 'info' : 'gray'),
                TextColumn::make('keywords_count')
                    ->label(__('moderation.rule.fields.keywords_count'))
                    ->counts('keywords'),
                IconColumn::make('is_enabled')
                    ->label(__('moderation.rule.fields.enabled_short'))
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
    public static function selectableChannelOptions(): array
    {
        $activeServerId = DiscordServer::query()->where('is_active', true)->value('id');

        return DiscordChannel::query()
            ->when($activeServerId !== null, fn ($query) => $query->where('server_id', $activeServerId))
            ->where('is_active', true)
            ->whereIn('channel_type', ['text', 'announcement', 'forum'])
            ->orderBy('position')
            ->orderBy('name')
            ->pluck('name', 'channel_id')
            ->map(fn (string $name): string => "#{$name}")
            ->all();
    }

    public static function isChannelScoped(ModerationRule $record): bool
    {
        $conditions = is_array($record->conditions_json) ? $record->conditions_json : [];
        $channelIds = is_array($conditions['channel_ids'] ?? null) ? array_filter($conditions['channel_ids']) : [];

        return ($conditions['scope_type'] ?? 'global') === 'channels' && $channelIds !== [];
    }

    public static function formatScopeLabel(ModerationRule $record): string
    {
        if (! self::isChannelScoped($record)) {
            return __('moderation.rule.fields.scope_global_short');
        }

        $conditions = is_array($record->conditions_json) ? $record->conditions_json : [];
        $channelIds = array_values(array_unique(array_filter(array_map('strval', $conditions['channel_ids'] ?? []))));
        $names = DiscordChannel::query()
            ->whereIn('channel_id', $channelIds)
            ->pluck('name', 'channel_id')
            ->all();

        return implode(', ', array_map(
            static fn (string $id): string => isset($names[$id]) ? "#{$names[$id]}" : $id,
            $channelIds,
        ));
    }

    public static function syncBulkKeywords(ModerationRule $rule, array $rawState): int
    {
        $rawKeywords = trim((string) ($rawState['bulk_keywords'] ?? ''));
        if ($rawKeywords === '') {
            return 0;
        }

        $terms = preg_split('/[\r\n,，]+/u', $rawKeywords) ?: [];
        $matchType = (string) ($rawState['bulk_match_type'] ?? 'contains');
        $warningMessage = filled($rawState['bulk_warning_message'] ?? null)
            ? (string) $rawState['bulk_warning_message']
            : null;

        $count = 0;
        foreach ($terms as $term) {
            $kw = trim($term);
            if ($kw === '') {
                continue;
            }

            ModerationKeyword::query()->updateOrCreate(
                [
                    'rule_id' => $rule->getKey(),
                    'keyword' => $kw,
                ],
                [
                    'category' => (string) $rule->rule_type,
                    'match_type' => $matchType,
                    'warning_message' => $warningMessage,
                    'is_enabled' => true,
                    'created_by' => auth()->id(),
                ],
            );
            $count++;
        }

        return $count;
    }

    public static function getRelations(): array
    {
        return [
            KeywordsRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListModerationRules::route('/'),
            'create' => CreateModerationRule::route('/create'),
            'edit' => EditModerationRule::route('/{record}/edit'),
        ];
    }
}
