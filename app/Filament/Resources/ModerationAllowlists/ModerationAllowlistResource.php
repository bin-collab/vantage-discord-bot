<?php

namespace App\Filament\Resources\ModerationAllowlists;

use App\Filament\Resources\ModerationAllowlists\Pages\CreateModerationAllowlist;
use App\Filament\Resources\ModerationAllowlists\Pages\EditModerationAllowlist;
use App\Filament\Resources\ModerationAllowlists\Pages\ListModerationAllowlists;
use App\Models\ModerationAllowlist;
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

    protected static string|UnitEnum|null $navigationGroup = '风控与审核管理';

    protected static ?string $navigationLabel = '白名单配置';

    protected static ?string $modelLabel = '风控白名单';

    protected static ?string $pluralModelLabel = '风控白名单';

    protected static ?int $navigationSort = 3;

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('白名单条目')
                    ->columns(2)
                    ->schema([
                        Select::make('allow_type')
                            ->label('白名单类型')
                            ->options([
                                'domain' => '可信域名 (Domain)',
                                'discord_user' => '豁免成员 (Discord User ID)',
                                'discord_role' => '豁免身份组 (Discord Role ID)',
                                'channel' => '豁免频道 (Discord Channel ID)',
                            ])
                            ->required(),
                        TextInput::make('value')
                            ->label('白名单值')
                            ->required()
                            ->maxLength(255),
                        Toggle::make('is_enabled')
                            ->label('启用')
                            ->default(true),
                        Textarea::make('notes')
                            ->label('备注')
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
                    ->label('类型')
                    ->badge(),
                TextColumn::make('value')
                    ->label('白名单值')
                    ->searchable(),
                TextColumn::make('notes')
                    ->label('备注')
                    ->limit(40),
                IconColumn::make('is_enabled')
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
            'index' => ListModerationAllowlists::route('/'),
            'create' => CreateModerationAllowlist::route('/create'),
            'edit' => EditModerationAllowlist::route('/{record}/edit'),
        ];
    }
}
