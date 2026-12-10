<?php

namespace App\Filament\Resources\DiscordRoles;

use App\Filament\Resources\DiscordRoles\Pages\CreateDiscordRole;
use App\Filament\Resources\DiscordRoles\Pages\EditDiscordRole;
use App\Filament\Resources\DiscordRoles\Pages\ListDiscordRoles;
use App\Models\DiscordRole;
use App\Models\User;
use App\Services\Discord\DiscordSyncService;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\ColorPicker;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\ColorColumn;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Throwable;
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

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('身份组信息（同步至 Discord 服务器）')
                    ->columns(2)
                    ->schema([
                        TextInput::make('name')
                            ->label('身份组名称')
                            ->required()
                            ->maxLength(100),
                        ColorPicker::make('color')
                            ->label('身份组颜色（可选）')
                            ->formatStateUsing(fn (mixed $state): ?string => is_int($state) || is_numeric($state)
                                ? DiscordSyncService::formatColorToHex((int) $state)
                                : (is_string($state) && $state !== '' ? $state : null))
                            ->dehydrateStateUsing(fn (mixed $state): int => DiscordSyncService::parseColorToInt($state)),
                        TextInput::make('role_id')
                            ->label('Discord Role ID')
                            ->disabled()
                            ->dehydrated(false)
                            ->visibleOn('edit'),
                    ]),
            ]);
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
                ColorColumn::make('color')
                    ->label('颜色')
                    ->getStateUsing(fn (DiscordRole $record): ?string => DiscordSyncService::formatColorToHex((int) $record->color)),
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
            ])
            ->recordActions([
                EditAction::make(),
                self::configureDeleteAction(DeleteAction::make()),
            ]);
    }

    public static function configureDeleteAction(DeleteAction $action): DeleteAction
    {
        return $action
            ->modalHeading('删除 Discord 身份组')
            ->modalDescription('此操作将同步删除 Discord 服务器上的对应身份组及本地镜像记录，无法撤销。')
            ->action(function (DiscordRole $record): void {
                /** @var User|null $actor */
                $actor = auth()->user();

                try {
                    app(DiscordSyncService::class)->deleteDiscordRole($record, $actor);
                    Notification::make()->title('身份组已同步删除')->success()->send();
                } catch (Throwable $exception) {
                    Notification::make()
                        ->title('删除 Discord 身份组失败')
                        ->body($exception->getMessage())
                        ->danger()
                        ->send();
                }
            });
    }

    public static function getRelations(): array
    {
        return [];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListDiscordRoles::route('/'),
            'create' => CreateDiscordRole::route('/create'),
            'edit' => EditDiscordRole::route('/{record}/edit'),
        ];
    }
}
