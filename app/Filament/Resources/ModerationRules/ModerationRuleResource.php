<?php

namespace App\Filament\Resources\ModerationRules;

use App\Enums\ModerationRiskLevel;
use App\Enums\ModerationRuleType;
use App\Filament\Resources\ModerationRules\Pages\CreateModerationRule;
use App\Filament\Resources\ModerationRules\Pages\EditModerationRule;
use App\Filament\Resources\ModerationRules\Pages\ListModerationRules;
use App\Models\ModerationRule;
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

    protected static ?string $navigationLabel = '风控规则引擎';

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
                            ->options(collect(ModerationRuleType::cases())->mapWithKeys(
                                fn (ModerationRuleType $type): array => [$type->value => $type->label()],
                            ))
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
                Section::make('刷屏频率参数 (仅刷屏规则生效)')
                    ->columns(2)
                    ->schema([
                        TextInput::make('conditions_json.max_messages_per_window')
                            ->label('窗口内最大消息数')
                            ->numeric()
                            ->default(5),
                        TextInput::make('conditions_json.window_seconds')
                            ->label('频率统计窗口 (秒)')
                            ->numeric()
                            ->default(15),
                        TextInput::make('conditions_json.max_duplicate_messages')
                            ->label('重复消息触发阈值')
                            ->numeric()
                            ->default(3),
                        TextInput::make('conditions_json.duplicate_window_seconds')
                            ->label('重复检测窗口 (秒)')
                            ->numeric()
                            ->default(60),
                    ]),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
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
                    ->formatStateUsing(fn (ModerationRuleType $state): string => $state->label())
                    ->color(fn (ModerationRuleType $state): string => $state->color()),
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

    public static function getRelations(): array
    {
        return [];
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
