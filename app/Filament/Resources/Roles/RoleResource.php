<?php

namespace App\Filament\Resources\Roles;

use App\Filament\Resources\Roles\Pages\CreateRole;
use App\Filament\Resources\Roles\Pages\EditRole;
use App\Filament\Resources\Roles\Pages\ListRoles;
use App\Models\Role;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use UnitEnum;

class RoleResource extends Resource
{
    protected static ?string $model = Role::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedShieldCheck;

    protected static string|UnitEnum|null $navigationGroup = '系统设置与安全审计';

    protected static ?string $navigationLabel = '角色与权限';

    protected static ?string $modelLabel = '角色';

    protected static ?string $pluralModelLabel = '角色与权限';

    protected static ?int $navigationSort = 2;

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('角色信息')
                    ->columns(2)
                    ->schema([
                        TextInput::make('name')
                            ->label('角色名称')
                            ->required()
                            ->maxLength(255),
                        TextInput::make('slug')
                            ->label('角色标识')
                            ->required()
                            ->unique(ignoreRecord: true)
                            ->disabled(fn (?Role $record): bool => $record?->is_system ?? false)
                            ->maxLength(64),
                        Textarea::make('description')
                            ->label('职责说明')
                            ->columnSpanFull()
                            ->rows(2),
                    ]),
                Section::make('权限分配')
                    ->schema([
                        CheckboxList::make('permissions')
                            ->label('包含权限')
                            ->relationship('permissions', 'name')
                            ->columns(3)
                            ->searchable(),
                    ]),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')
                    ->label('角色名称')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('slug')
                    ->label('标识')
                    ->badge(),
                IconColumn::make('is_system')
                    ->label('系统内置')
                    ->boolean(),
                TextColumn::make('permissions_count')
                    ->label('权限数')
                    ->counts('permissions')
                    ->sortable(),
                TextColumn::make('users_count')
                    ->label('员工数')
                    ->counts('users')
                    ->sortable(),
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
            'index' => ListRoles::route('/'),
            'create' => CreateRole::route('/create'),
            'edit' => EditRole::route('/{record}/edit'),
        ];
    }
}
