<?php

namespace App\Filament\Resources\Users;

use App\Enums\AdminNavigationGroup;
use App\Enums\StaffRole;
use App\Filament\Resources\Users\Pages\CreateUser;
use App\Filament\Resources\Users\Pages\EditUser;
use App\Filament\Resources\Users\Pages\ListUsers;
use App\Models\User;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Hash;
use UnitEnum;

class UserResource extends Resource
{
    protected static ?string $model = User::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUsers;

    protected static string|UnitEnum|null $navigationGroup = AdminNavigationGroup::System;

    protected static ?int $navigationSort = 1;

    public static function getNavigationLabel(): string
    {
        return __('system.user.nav_label');
    }

    public static function getModelLabel(): string
    {
        return __('system.user.model_label');
    }

    public static function getPluralModelLabel(): string
    {
        return __('system.user.plural_label');
    }

    public static function getEloquentQuery(): Builder
    {
        $query = parent::getEloquentQuery();
        $currentUser = auth()->user();

        if (! ($currentUser instanceof User && $currentUser->isOwner())) {
            $query->whereDoesntHave('roles', fn (Builder $q): Builder => $q->where('slug', StaffRole::Owner->value));
        }

        return $query;
    }

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make(__('system.user.sections.profile'))
                    ->columns(2)
                    ->schema([
                        TextInput::make('name')
                            ->label(__('system.user.fields.name'))
                            ->required()
                            ->maxLength(255),
                        TextInput::make('email')
                            ->label(__('system.user.fields.email'))
                            ->email()
                            ->required()
                            ->unique(ignoreRecord: true)
                            ->maxLength(255),
                        TextInput::make('discord_user_id')
                            ->label(__('system.user.fields.discord_user_id'))
                            ->unique(ignoreRecord: true)
                            ->maxLength(32)
                            ->helperText(__('system.user.fields.discord_user_id_help')),
                        TextInput::make('password')
                            ->label(__('system.user.fields.password'))
                            ->password()
                            ->revealable()
                            ->dehydrateStateUsing(fn (?string $state): ?string => filled($state) ? Hash::make($state) : null)
                            ->dehydrated(fn (?string $state): bool => filled($state))
                            ->required(fn (string $operation): bool => $operation === 'create')
                            ->minLength(8),
                        Toggle::make('is_active')
                            ->label(__('system.user.fields.is_active'))
                            ->default(true)
                            ->helperText(__('system.user.fields.is_active_help')),
                    ]),
                Section::make(__('system.user.sections.roles'))
                    ->schema([
                        Select::make('roles')
                            ->label(__('system.user.fields.roles'))
                            ->relationship(
                                name: 'roles',
                                titleAttribute: 'name',
                                modifyQueryUsing: function (Builder $query): Builder {
                                    $currentUser = auth()->user();
                                    if (! ($currentUser instanceof User && $currentUser->isOwner())) {
                                        $query->where('slug', '!=', StaffRole::Owner->value);

                                        $heldSlugs = $currentUser instanceof User ? $currentUser->permissionSlugs() : [];
                                        if ($heldSlugs === []) {
                                            $query->whereDoesntHave('permissions');
                                        } else {
                                            $query->whereDoesntHave('permissions', fn (Builder $q): Builder => $q->whereNotIn('slug', $heldSlugs));
                                        }
                                    }

                                    return $query->orderBy('id');
                                },
                            )
                            ->multiple()
                            ->preload()
                            ->required()
                            ->helperText(function (): string {
                                $currentUser = auth()->user();

                                return $currentUser instanceof User && $currentUser->isOwner()
                                    ? __('system.user.fields.roles_help_owner')
                                    : __('system.user.fields.roles_help_staff');
                            }),
                    ]),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')
                    ->label(__('system.user.fields.name'))
                    ->searchable()
                    ->sortable(),
                TextColumn::make('email')
                    ->label(__('system.user.fields.email'))
                    ->searchable()
                    ->sortable(),
                TextColumn::make('discord_user_id')
                    ->label(__('system.user.fields.discord_id_short'))
                    ->placeholder(__('system.user.fields.unbound'))
                    ->searchable(),
                TextColumn::make('roles.name')
                    ->label(__('system.user.fields.roles_short'))
                    ->badge()
                    ->separator(', '),
                IconColumn::make('is_active')
                    ->label(__('system.user.fields.status'))
                    ->boolean(),
                TextColumn::make('last_login_at')
                    ->label(__('system.user.fields.last_login_at'))
                    ->dateTime('Y-m-d H:i')
                    ->placeholder(__('system.user.fields.never_logged_in'))
                    ->sortable(),
            ])
            ->filters([
                TernaryFilter::make('is_active')
                    ->label(__('system.user.fields.is_active_filter')),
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
            'index' => ListUsers::route('/'),
            'create' => CreateUser::route('/create'),
            'edit' => EditUser::route('/{record}/edit'),
        ];
    }
}
