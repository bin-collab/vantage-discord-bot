<?php

namespace App\Filament\Resources\PartnerLevels;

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

    protected static string|UnitEnum|null $navigationGroup = '成员管理';

    protected static ?string $navigationLabel = '等级与身份组映射';

    protected static ?string $modelLabel = '成员等级';

    protected static ?string $pluralModelLabel = '成员等级';

    protected static ?int $navigationSort = 2;

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('等级定义')
                    ->columns(2)
                    ->schema([
                        TextInput::make('name')
                            ->label('等级名称')
                            ->required()
                            ->maxLength(255),
                        TextInput::make('code')
                            ->label('等级代码')
                            ->required()
                            ->unique(ignoreRecord: true)
                            ->maxLength(32),
                        TextInput::make('sort_order')
                            ->label('排序值')
                            ->numeric()
                            ->default(0),
                        Toggle::make('is_active')
                            ->label('启用')
                            ->default(true),
                        Textarea::make('description')
                            ->label('说明')
                            ->columnSpanFull()
                            ->rows(2),
                    ]),
                Section::make('Discord 身份组映射')
                    ->description('设置该等级在 Discord 服务器对应的身份组，变更成员等级时会自动同步这些身份组。')
                    ->schema([
                        Repeater::make('roleMappings')
                            ->label('映射列表')
                            ->relationship()
                            ->columns(3)
                            ->schema([
                                Select::make('server_id')
                                    ->label('Discord 服务器')
                                    ->relationship('server', 'name')
                                    ->required()
                                    ->preload(),
                                Select::make('discord_role_id')
                                    ->label('Discord 身份组')
                                    ->options(fn (): array => DiscordRole::query()
                                        ->where('is_active', true)
                                        ->orderByDesc('position')
                                        ->pluck('name', 'id')
                                        ->all())
                                    ->searchable()
                                    ->required(),
                                Toggle::make('is_primary')
                                    ->label('主等级身份组')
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
                    ->label('等级名称')
                    ->sortable()
                    ->searchable(),
                TextColumn::make('code')
                    ->label('代码')
                    ->badge(),
                TextColumn::make('roleMappings.discordRole.name')
                    ->label('映射 Discord Role')
                    ->badge()
                    ->placeholder('未映射'),
                TextColumn::make('partners_count')
                    ->label('成员数')
                    ->counts('partners')
                    ->sortable(),
                TextColumn::make('sort_order')
                    ->label('排序')
                    ->sortable(),
                IconColumn::make('is_active')
                    ->label('启用')
                    ->boolean(),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make()
                    ->modalDescription('删除后将清除该等级的身份组映射与频道访问规则，已关联成员的等级将置空（不会删除 Discord 服务器中的身份组）。'),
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
