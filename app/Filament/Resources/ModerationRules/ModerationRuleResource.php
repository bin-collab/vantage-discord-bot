<?php

namespace App\Filament\Resources\ModerationRules;

use App\Enums\ModerationRiskLevel;
use App\Enums\ModerationRuleType as ModerationRuleTypeEnum;
use App\Filament\Resources\ModerationRules\Pages\CreateModerationRule;
use App\Filament\Resources\ModerationRules\Pages\EditModerationRule;
use App\Filament\Resources\ModerationRules\Pages\ListModerationRules;
use App\Filament\Resources\ModerationRules\RelationManagers\KeywordsRelationManager;
use App\Models\ModerationKeyword;
use App\Models\ModerationRule;
use App\Models\ModerationRuleType;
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

class ModerationRuleResource extends Resource
{
    protected static ?string $model = ModerationRule::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedShieldExclamation;

    protected static string|UnitEnum|null $navigationGroup = '风控与审核管理';

    protected static ?string $navigationLabel = '风控规则';

    protected static ?string $modelLabel = '风控规则';

    protected static ?string $pluralModelLabel = '风控规则';

    protected static ?int $navigationSort = 1;

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('规则基本信息')
                    ->columns(2)
                    ->schema([
                        TextInput::make('name')
                            ->label('规则名称')
                            ->required()
                            ->maxLength(255),
                        Select::make('rule_type')
                            ->label('规则类型')
                            ->options(fn (): array => ModerationRuleType::query()
                                ->where('is_active', true)
                                ->orderBy('id')
                                ->pluck('name', 'code')
                                ->all())
                            ->searchable()
                            ->required(),
                        Select::make('risk_level')
                            ->label('风险等级')
                            ->options(collect(ModerationRiskLevel::cases())->mapWithKeys(
                                fn (ModerationRiskLevel $level): array => [$level->value => $level->label()],
                            ))
                            ->required(),
                        TextInput::make('priority')
                            ->label('优先级 (越小越优先)')
                            ->numeric()
                            ->default(100)
                            ->required(),
                        Toggle::make('is_enabled')
                            ->label('启用规则')
                            ->default(true),
                        Textarea::make('description')
                            ->label('规则说明')
                            ->columnSpanFull()
                            ->rows(2),
                    ]),
                Section::make('自动处置动作')
                    ->columns(2)
                    ->schema([
                        Toggle::make('actions_json.delete_message')
                            ->label('立即删除违规消息')
                            ->default(true),
                        Toggle::make('actions_json.warn_user')
                            ->label('发送违规提示')
                            ->default(true),
                        TextInput::make('actions_json.timeout_minutes')
                            ->label('自动禁言时长 (分钟, 0 表示不禁言)')
                            ->numeric()
                            ->default(15)
                            ->minValue(0),
                        Toggle::make('actions_json.notify_compliance')
                            ->label('升级通报至合规团队')
                            ->default(false),
                    ]),
                Section::make('敏感词 / 域名批量配置（可选）')
                    ->description('可直接用逗号或换行一次填入多个词条，保存规则时自动写入并关联到本规则。')
                    ->columns(2)
                    ->schema([
                        Textarea::make('bulk_keywords')
                            ->label('关键词 / 域名列表（逗号或换行分隔）')
                            ->rows(3)
                            ->placeholder("例如：换平台, 返佣高, 私聊客服\n或每行一个词条")
                            ->columnSpanFull()
                            ->dehydrated(false),
                        Select::make('bulk_match_type')
                            ->label('批量词条匹配模式')
                            ->options([
                                'contains' => '包含匹配 (Contains)',
                                'domain' => '域名匹配 (Domain)',
                                'exact' => '完全匹配 (Exact)',
                                'regex' => '正则匹配 (Regex)',
                            ])
                            ->default('contains')
                            ->dehydrated(false),
                        Textarea::make('bulk_warning_message')
                            ->label('批量词条自定义回复文案')
                            ->rows(2)
                            ->placeholder('留空则使用规则类型默认文案或系统默认提示')
                            ->dehydrated(false),
                    ]),
                Section::make('刷屏频率检测')
                    ->columns(2)
                    ->schema([
                        Toggle::make('conditions_json.spam_flood_enabled')
                            ->label('启用刷屏频率检测')
                            ->helperText('开启后，本规则将按以下频率/重复阈值检测刷屏。')
                            ->default(false)
                            ->live()
                            ->columnSpanFull(),
                        TextInput::make('conditions_json.max_messages_per_window')
                            ->label('窗口内最大消息数')
                            ->numeric()
                            ->default(5)
                            ->visible(fn ($get): bool => (bool) $get('conditions_json.spam_flood_enabled')),
                        TextInput::make('conditions_json.window_seconds')
                            ->label('频率统计窗口 (秒)')
                            ->numeric()
                            ->default(15)
                            ->visible(fn ($get): bool => (bool) $get('conditions_json.spam_flood_enabled')),
                        TextInput::make('conditions_json.max_duplicate_messages')
                            ->label('重复消息触发阈值')
                            ->numeric()
                            ->default(3)
                            ->visible(fn ($get): bool => (bool) $get('conditions_json.spam_flood_enabled')),
                        TextInput::make('conditions_json.duplicate_window_seconds')
                            ->label('重复检测窗口 (秒)')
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
                    ->label('优先级')
                    ->sortable(),
                TextColumn::make('name')
                    ->label('规则名称')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('rule_type')
                    ->label('类型')
                    ->badge()
                    ->formatStateUsing(fn (string $state, ModerationRule $record): string => $record->ruleTypeRecord?->name
                        ?? ModerationRuleTypeEnum::tryFrom($state)?->label()
                        ?? $state)
                    ->color(fn (string $state, ModerationRule $record): string => $record->ruleTypeRecord?->color
                        ?? ModerationRuleTypeEnum::tryFrom($state)?->color()
                        ?? 'gray'),
                TextColumn::make('risk_level')
                    ->label('风险等级')
                    ->badge()
                    ->formatStateUsing(fn (ModerationRiskLevel $state): string => $state->label())
                    ->color(fn (ModerationRiskLevel $state): string => $state->color()),
                TextColumn::make('keywords_count')
                    ->label('关联词条数')
                    ->counts('keywords'),
                IconColumn::make('is_enabled')
                    ->label('启用')
                    ->boolean(),
            ])
            ->recordActions([
                EditAction::make(),
            ]);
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
