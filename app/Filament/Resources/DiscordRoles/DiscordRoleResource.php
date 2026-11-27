<?php

namespace App\Filament\Resources\DiscordRoles;

use App\Filament\Resources\DiscordRoles\Pages\ListDiscordRoles;
use App\Models\DiscordRole;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use UnitEnum;

class DiscordRoleResource extends Resource
{
    protected static ?string $model = DiscordRole::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedIdentification;

    protected static string|UnitEnum|null $navigationGroup = '社群与频道管理';

    protected static ?string $navigationLabel = '身份组镜像';

    protected static ?string $modelLabel = 'Discord 身份组';

    protected static ?string $pluralModelLabel = 'Discord 身份组';

    protected static ?int $navigationSort = 2;

    public static function canCreate(): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('position', 'desc')
            ->columns([
                TextColumn::make('name')
                    ->label('身份组名称')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('role_id')
                    ->label('Role ID')
                    ->copyable()
                    ->searchable(),
                TextColumn::make('position')
                    ->label('层级')
                    ->sortable(),
                IconColumn::make('is_managed')
                    ->label('托管组')
                    ->boolean(),
                IconColumn::make('is_active')
                    ->label('存在')
                    ->boolean(),
                TextColumn::make('synced_at')
                    ->label('最后同步')
                    ->dateTime('Y-m-d H:i')
                    ->sortable(),
            ]);
    }

    public static function getRelations(): array
    {
        return [];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListDiscordRoles::route('/'),
        ];
    }
}
