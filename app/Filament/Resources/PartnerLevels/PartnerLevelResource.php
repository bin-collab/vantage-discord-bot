<?php

namespace App\Filament\Resources\PartnerLevels;

use App\Enums\AdminNavigationGroup;
use App\Filament\Resources\PartnerLevels\Pages\CreatePartnerLevel;
use App\Filament\Resources\PartnerLevels\Pages\EditPartnerLevel;
use App\Filament\Resources\PartnerLevels\Pages\ListPartnerLevels;
use App\Models\DiscordRole;
use App\Models\PartnerLevel;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Repeater;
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

class PartnerLevelResource extends Resource
{
    protected static ?string $model = PartnerLevel::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedTag;

    protected static string|UnitEnum|null $navigationGroup = AdminNavigationGroup::Members;

    protected static ?int $navigationSort = 2;

    public static function getNavigationLabel(): string
    {
        return __('members.level.nav_label');
    }

    public static function getModelLabel(): string
    {
        return __('members.level.model_label');
    }

    public static function getPluralModelLabel(): string
    {
        return __('members.level.plural_label');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make(__('members.level.sections.definition'))
                    ->columns(2)
                    ->schema([
                        TextInput::make('name')
                            ->label(__('members.level.fields.name'))
                            ->required()
                            ->maxLength(255),
                        TextInput::make('code')
                            ->label(__('members.level.fields.code'))
                            ->required()
                            ->unique(ignoreRecord: true)
                            ->maxLength(32),
                        TextInput::make('sort_order')
                            ->label(__('members.level.fields.sort_order'))
                            ->numeric()
                            ->default(0),
                        Toggle::make('is_active')
                            ->label(__('members.level.fields.is_active'))
                            ->default(true),
                        Textarea::make('description')
                            ->label(__('members.level.fields.description'))
                            ->columnSpanFull()
                            ->rows(2),
                    ]),
                Section::make(__('members.level.sections.role_mappings'))
                    ->description(__('members.level.sections.role_mappings_desc'))
                    ->schema([
                        Repeater::make('roleMappings')
                            ->label(__('members.level.fields.mappings'))
                            ->relationship()
                            ->columns(3)
                            ->schema([
                                Select::make('server_id')
                                    ->label(__('members.level.fields.server'))
                                    ->relationship('server', 'name')
                                    ->required()
                                    ->preload(),
                                Select::make('discord_role_id')
                                    ->label(__('members.level.fields.discord_role'))
                                    ->options(fn (): array => DiscordRole::query()
                                        ->where('is_active', true)
                                        ->orderByDesc('position')
                                        ->pluck('name', 'id')
                                        ->all())
                                    ->searchable()
                                    ->required(),
                                Toggle::make('is_primary')
                                    ->label(__('members.level.fields.is_primary'))
                                    ->default(true),
                            ]),
                    ]),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('sort_order')
            ->columns([
                TextColumn::make('name')
                    ->label(__('members.level.fields.name'))
                    ->sortable()
                    ->searchable(),
                TextColumn::make('code')
                    ->label(__('members.level.fields.code_short'))
                    ->badge(),
                TextColumn::make('roleMappings.discordRole.name')
                    ->label(__('members.level.fields.mapped_role'))
                    ->badge()
                    ->placeholder(__('members.level.fields.unmapped')),
                TextColumn::make('partners_count')
                    ->label(__('members.level.fields.partners_count'))
                    ->counts('partners')
                    ->sortable(),
                TextColumn::make('sort_order')
                    ->label(__('members.level.fields.sort_short'))
                    ->sortable(),
                IconColumn::make('is_active')
                    ->label(__('members.level.fields.is_active'))
                    ->boolean(),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make()
                    ->modalDescription(__('members.level.actions.delete_description')),
            ]);
    }

    public static function getRelations(): array
    {
        return [];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListPartnerLevels::route('/'),
            'create' => CreatePartnerLevel::route('/create'),
            'edit' => EditPartnerLevel::route('/{record}/edit'),
        ];
    }
}
