<?php

namespace App\Filament\Resources\ModerationRuleTypes;

use App\Filament\Resources\ModerationRuleTypes\Pages\CreateModerationRuleType;
use App\Filament\Resources\ModerationRuleTypes\Pages\EditModerationRuleType;
use App\Filament\Resources\ModerationRuleTypes\Pages\ListModerationRuleTypes;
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

class ModerationRuleTypeResource extends Resource
{
    protected static ?string $model = ModerationRuleType::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedTag;

    protected static string|UnitEnum|null $navigationGroup = '风控与审核管理';

    protected static ?string $navigationLabel = '风控规则类型';

    protected static ?string $modelLabel = '风控规则类型';

    protected static ?string $pluralModelLabel = '风控规则类型';

    protected static ?int $navigationSort = 2;

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('规则类型定义')
                    ->columns(2)
                    ->schema([
                        TextInput::make('name')
                            ->label('类型名称')
                            ->required()
                            ->maxLength(100),
                        Select::make('color')
                            ->label('徽章颜色')
                            ->options([
                                'danger' => '红色 (danger)',
                                'warning' => '橙色 (warning)',
                                'info' => '蓝色 (info)',
                                'success' => '绿色 (success)',
                                'primary' => '主题色 (primary)',
                                'gray' => '灰色 (gray)',
                            ])
                            ->default('gray')
                            ->required(),
                        Toggle::make('is_active')
                            ->label('启用')
                            ->default(true),
                        Textarea::make('warning_message')
                            ->label('默认回复文案（可选）')
                            ->helperText('当命中该类型的词条未单独设置回复文案时使用；留空则使用系统默认提示。')
                            ->rows(2)
                            ->columnSpanFull(),
                    ]),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')
                    ->label('类型名称')
                    ->badge()
                    ->color(fn (ModerationRuleType $record): string => $record->color ?: 'gray')
                    ->searchable(),
                TextColumn::make('rules_count')
                    ->label('关联规则数')
                    ->counts('rules'),
                IconColumn::make('is_active')
                    ->label('启用')
                    ->boolean(),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make(),
            ]);
    }

    public static function getRelations(): array
    {
        return [];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListModerationRuleTypes::route('/'),
            'create' => CreateModerationRuleType::route('/create'),
            'edit' => EditModerationRuleType::route('/{record}/edit'),
        ];
    }
}
