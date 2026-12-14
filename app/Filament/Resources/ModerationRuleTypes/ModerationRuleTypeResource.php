<?php

namespace App\Filament\Resources\ModerationRuleTypes;

use App\Enums\AdminNavigationGroup;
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

    protected static string|UnitEnum|null $navigationGroup = AdminNavigationGroup::Moderation;

    protected static ?int $navigationSort = 2;

    public static function getNavigationLabel(): string
    {
        return __('moderation.rule_type.nav_label');
    }

    public static function getModelLabel(): string
    {
        return __('moderation.rule_type.model_label');
    }

    public static function getPluralModelLabel(): string
    {
        return __('moderation.rule_type.plural_label');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make(__('moderation.rule_type.sections.definition'))
                    ->columns(2)
                    ->schema([
                        TextInput::make('name')
                            ->label(__('moderation.rule_type.fields.name'))
                            ->required()
                            ->maxLength(100),
                        Select::make('color')
                            ->label(__('moderation.rule_type.fields.color'))
                            ->options([
                                'danger' => __('moderation.rule_type.colors.danger'),
                                'warning' => __('moderation.rule_type.colors.warning'),
                                'info' => __('moderation.rule_type.colors.info'),
                                'success' => __('moderation.rule_type.colors.success'),
                                'primary' => __('moderation.rule_type.colors.primary'),
                                'gray' => __('moderation.rule_type.colors.gray'),
                            ])
                            ->default('gray')
                            ->required(),
                        Toggle::make('is_active')
                            ->label(__('moderation.rule_type.fields.is_active'))
                            ->default(true),
                        Textarea::make('warning_message')
                            ->label(__('moderation.rule_type.fields.warning_message'))
                            ->helperText(__('moderation.rule_type.fields.warning_message_help'))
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
                    ->label(__('moderation.rule_type.fields.name'))
                    ->badge()
                    ->color(fn (ModerationRuleType $record): string => $record->color ?: 'gray')
                    ->searchable(),
                TextColumn::make('rules_count')
                    ->label(__('moderation.rule_type.fields.rules_count'))
                    ->counts('rules'),
                IconColumn::make('is_active')
                    ->label(__('moderation.rule_type.fields.is_active'))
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
