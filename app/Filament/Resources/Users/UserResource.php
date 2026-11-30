<?php

namespace App\Filament\Resources\Users;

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

    protected static string|UnitEnum|null $navigationGroup = '系统设置与安全审计';

    protected static ?string $navigationLabel = '员工账号';

    protected static ?string $modelLabel = '员工';

    protected static ?string $pluralModelLabel = '员工账号';

    protected static ?int $navigationSort = 1;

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
                Section::make('基本资料与安全状态')
                    ->columns(2)
                    ->schema([
                        TextInput::make('name')
                            ->label('姓名')
                            ->required()
                            ->maxLength(255),
                        TextInput::make('email')
                            ->label('邮箱')
                            ->email()
                            ->required()
                            ->unique(ignoreRecord: true)
                            ->maxLength(255),
                        TextInput::make('discord_user_id')
                            ->label('绑定 Discord User ID')
                            ->unique(ignoreRecord: true)
                            ->maxLength(32)
                            ->helperText('绑定后，该员工可直接在 Discord 工单私有线程内回复并同步回后台。'),
                        TextInput::make('password')
                            ->label('密码')
                            ->password()
                            ->revealable()
                            ->dehydrateStateUsing(fn (?string $state): ?string => filled($state) ? Hash::make($state) : null)
                            ->dehydrated(fn (?string $state): bool => filled($state))
                            ->required(fn (string $operation): bool => $operation === 'create')
                            ->minLength(8),
                        Toggle::make('is_active')
                            ->label('启用账号')
                            ->default(true)
                            ->helperText('禁用后该员工将立即无法登录管理后台。'),
                    ]),
                Section::make('角色权限分配')
                    ->schema([
                        Select::make('roles')
                            ->label('所属角色')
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
                                    ? 'Owner 最高权限角色仅允许现有 Owner 分配。'
                                    : '可为员工分配一个或多个工作角色。';
                            }),
                    ]),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')
                    ->label('姓名')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('email')
                    ->label('邮箱')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('discord_user_id')
                    ->label('Discord ID')
                    ->placeholder('未绑定')
                    ->searchable(),
                TextColumn::make('roles.name')
                    ->label('角色')
                    ->badge()
                    ->separator(', '),
                IconColumn::make('is_active')
                    ->label('状态')
                    ->boolean(),
                TextColumn::make('last_login_at')
                    ->label('最近登录')
                    ->dateTime('Y-m-d H:i')
                    ->placeholder('尚未登录')
                    ->sortable(),
            ])
            ->filters([
                TernaryFilter::make('is_active')
                    ->label('账号启用状态'),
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
