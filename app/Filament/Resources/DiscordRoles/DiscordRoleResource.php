<?php

namespace App\Filament\Resources\DiscordRoles;

use App\Enums\AdminNavigationGroup;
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

    protected static string|UnitEnum|null $navigationGroup = AdminNavigationGroup::Community;

    protected static ?int $navigationSort = 2;

    public static function getNavigationLabel(): string
    {
        return __('community.role.nav_label');
    }

    public static function getModelLabel(): string
    {
        return __('community.role.model_label');
    }

    public static function getPluralModelLabel(): string
    {
        return __('community.role.plural_label');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make(__('community.role.sections.info'))
                    ->columns(2)
                    ->schema([
                        TextInput::make('name')
                            ->label(__('community.role.fields.name'))
                            ->required()
                            ->maxLength(100),
                        ColorPicker::make('color')
                            ->label(__('community.role.fields.color_optional'))
                            ->formatStateUsing(fn (mixed $state): ?string => is_int($state) || is_numeric($state)
                                ? DiscordSyncService::formatColorToHex((int) $state)
                                : (is_string($state) && $state !== '' ? $state : null))
                            ->dehydrateStateUsing(fn (mixed $state): int => DiscordSyncService::parseColorToInt($state)),
                        TextInput::make('role_id')
                            ->label(__('community.role.fields.role_id_full'))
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
                    ->label(__('community.role.fields.name'))
                    ->searchable()
                    ->sortable(),
                ColorColumn::make('color')
                    ->label(__('community.role.fields.color'))
                    ->getStateUsing(fn (DiscordRole $record): ?string => DiscordSyncService::formatColorToHex((int) $record->color)),
                TextColumn::make('role_id')
                    ->label(__('community.role.fields.role_id'))
                    ->copyable()
                    ->searchable(),
                TextColumn::make('position')
                    ->label(__('community.role.fields.position'))
                    ->sortable(),
                IconColumn::make('is_managed')
                    ->label(__('community.role.fields.is_managed'))
                    ->boolean(),
                IconColumn::make('is_active')
                    ->label(__('community.role.fields.is_active'))
                    ->boolean(),
                TextColumn::make('synced_at')
                    ->label(__('community.role.fields.synced_at'))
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
            ->modalHeading(__('community.role.actions.delete_heading'))
            ->modalDescription(__('community.role.actions.delete_description'))
            ->action(function (DiscordRole $record): void {
                /** @var User|null $actor */
                $actor = auth()->user();

                try {
                    app(DiscordSyncService::class)->deleteDiscordRole($record, $actor);
                    Notification::make()->title(__('community.role.notifications.deleted'))->success()->send();
                } catch (Throwable $exception) {
                    Notification::make()
                        ->title(__('community.role.notifications.delete_failed'))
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
