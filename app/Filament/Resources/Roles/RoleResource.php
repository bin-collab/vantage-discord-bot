<?php

namespace App\Filament\Resources\Roles;

use App\Enums\AdminNavigationGroup;
use App\Enums\StaffRole;
use App\Filament\Resources\Roles\Pages\CreateRole;
use App\Filament\Resources\Roles\Pages\EditRole;
use App\Filament\Resources\Roles\Pages\ListRoles;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

class RoleResource extends Resource
{
    protected static ?string $model = Role::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedShieldCheck;

    protected static string|UnitEnum|null $navigationGroup = AdminNavigationGroup::System;

    protected static ?int $navigationSort = 2;

    public static function getNavigationLabel(): string
    {
        return __('system.role.nav_label');
    }

    public static function getModelLabel(): string
    {
        return __('system.role.model_label');
    }

    public static function getPluralModelLabel(): string
    {
        return __('system.role.plural_label');
    }

    /**
     * Module definitions aligned with the admin navigation structure.
     *
     * @return array<string, array{label: string, description: string, groups: list<string>}>
     */
    public static function permissionModuleDefinitions(): array
    {
        return [
            'overview' => [
                'label' => __('system.role.modules.overview.label'),
                'description' => __('system.role.modules.overview.description'),
                'groups' => ['dashboard', 'bot'],
            ],
            'partners' => [
                'label' => __('system.role.modules.partners.label'),
                'description' => __('system.role.modules.partners.description'),
                'groups' => ['partners'],
            ],
            'channels' => [
                'label' => __('system.role.modules.channels.label'),
                'description' => __('system.role.modules.channels.description'),
                'groups' => ['channels'],
            ],
            'moderation' => [
                'label' => __('system.role.modules.moderation.label'),
                'description' => __('system.role.modules.moderation.description'),
                'groups' => ['moderation', 'compliance'],
            ],
            'ai' => [
                'label' => __('system.role.modules.ai.label'),
                'description' => __('system.role.modules.ai.description'),
                'groups' => ['ai'],
            ],
            'tickets' => [
                'label' => __('system.role.modules.tickets.label'),
                'description' => __('system.role.modules.tickets.description'),
                'groups' => ['tickets'],
            ],
            'content' => [
                'label' => __('system.role.modules.content.label'),
                'description' => __('system.role.modules.content.description'),
                'groups' => ['content'],
            ],
            'analytics' => [
                'label' => __('system.role.modules.analytics.label'),
                'description' => __('system.role.modules.analytics.description'),
                'groups' => ['analytics'],
            ],
            'security' => [
                'label' => __('system.role.modules.security.label'),
                'description' => __('system.role.modules.security.description'),
                'groups' => ['security'],
            ],
        ];
    }

    public static function getEloquentQuery(): Builder
    {
        $query = parent::getEloquentQuery();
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

        return $query;
    }

    public static function form(Schema $schema): Schema
    {
        $currentUser = auth()->user();
        $isOwner = $currentUser instanceof User && $currentUser->isOwner();
        $heldSlugs = $currentUser instanceof User && ! $isOwner ? $currentUser->permissionSlugs() : [];

        $allPermissions = Permission::query()
            ->when(! $isOwner, function (Builder $query) use ($heldSlugs): Builder {
                $query->where('slug', '!=', 'roles.manage');

                if ($heldSlugs === []) {
                    return $query->whereRaw('1 = 0');
                }

                return $query->whereIn('slug', $heldSlugs);
            })
            ->orderBy('id')
            ->get()
            ->groupBy('group');

        $moduleSections = [];
        foreach (static::permissionModuleDefinitions() as $moduleKey => $definition) {
            $modulePermissions = collect();
            foreach ($definition['groups'] as $groupName) {
                $modulePermissions = $modulePermissions->concat($allPermissions->get($groupName, collect()));
            }

            if ($modulePermissions->isEmpty()) {
                continue;
            }

            $options = $modulePermissions
                ->mapWithKeys(fn (Permission $permission): array => [
                    $permission->getKey() => $permission->name,
                ])
                ->all();

            $descriptions = $modulePermissions
                ->mapWithKeys(function (Permission $permission): array {
                    $detail = filled($permission->description)
                        ? "{$permission->description}（{$permission->slug}）"
                        : $permission->slug;

                    return [$permission->getKey() => $detail];
                })
                ->all();

            $moduleSections[] = Section::make($definition['label'])
                ->description($definition['description'])
                ->compact()
                ->schema([
                    CheckboxList::make("permissions_group_{$moduleKey}")
                        ->hiddenLabel()
                        ->options($options)
                        ->descriptions($descriptions)
                        ->bulkToggleable()
                        ->selectAllAction(fn ($action) => $action->label(__('system.role.actions.select_all_module')))
                        ->deselectAllAction(fn ($action) => $action->label(__('system.role.actions.deselect_all_module')))
                        ->disableOptionWhen(function (string $value) use ($modulePermissions): bool {
                            $currentUser = auth()->user();
                            if ($currentUser instanceof User && $currentUser->isOwner()) {
                                return false;
                            }

                            $target = $modulePermissions->firstWhere('id', (int) $value);

                            return $target?->slug === 'roles.manage';
                        })
                        ->columns(1),
                ]);
        }

        return $schema
            ->components([
                Section::make(__('system.role.sections.info'))
                    ->columns(2)
                    ->columnSpanFull()
                    ->schema([
                        TextInput::make('name')
                            ->label(__('system.role.fields.name'))
                            ->required()
                            ->maxLength(255),
                        TextInput::make('slug')
                            ->label(__('system.role.fields.slug'))
                            ->required()
                            ->unique(ignoreRecord: true)
                            ->disabled(fn (?Role $record): bool => $record?->is_system ?? false)
                            ->dehydrated(fn (?Role $record): bool => ! ($record?->is_system ?? false))
                            ->maxLength(64),
                        Textarea::make('description')
                            ->label(__('system.role.fields.description'))
                            ->columnSpanFull()
                            ->rows(2),
                    ]),
                Section::make(__('system.role.sections.permissions'))
                    ->description(
                        $isOwner
                            ? __('system.role.sections.permissions_desc_owner')
                            : __('system.role.sections.permissions_desc_staff'),
                    )
                    ->columnSpanFull()
                    ->schema([
                        Grid::make(['default' => 1, 'lg' => 2])
                            ->schema($moduleSections),
                    ]),
            ]);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function hydrateGroupedPermissions(Role $role, array $data): array
    {
        $assignedIds = $role->permissions()->pluck('permissions.id')->map(fn ($id): int => (int) $id)->all();
        $permissionsByGroup = Permission::query()->get(['id', 'group'])->groupBy('group');

        foreach (static::permissionModuleDefinitions() as $moduleKey => $definition) {
            $groupPermissionIds = [];
            foreach ($definition['groups'] as $groupName) {
                foreach ($permissionsByGroup->get($groupName, collect()) as $permission) {
                    $groupPermissionIds[] = (int) $permission->getKey();
                }
            }

            $data["permissions_group_{$moduleKey}"] = array_values(array_intersect($assignedIds, $groupPermissionIds));
        }

        return $data;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return list<int>
     */
    public static function extractSelectedPermissionIds(array &$data, ?User $actor = null, ?Role $existingRole = null): array
    {
        $selectedIds = [];
        foreach (array_keys(static::permissionModuleDefinitions()) as $moduleKey) {
            $field = "permissions_group_{$moduleKey}";
            $values = $data[$field] ?? [];
            unset($data[$field]);

            if (is_array($values)) {
                foreach ($values as $id) {
                    $selectedIds[] = (int) $id;
                }
            }
        }

        $selectedIds = array_values(array_unique(array_filter($selectedIds, fn (int $id): bool => $id > 0)));

        if (! ($actor instanceof User && $actor->isOwner())) {
            $heldSlugs = $actor instanceof User ? $actor->permissionSlugs() : [];
            $allowedIds = $heldSlugs === []
                ? []
                : Permission::query()
                    ->where('slug', '!=', 'roles.manage')
                    ->whereIn('slug', $heldSlugs)
                    ->pluck('id')
                    ->map(fn ($id): int => (int) $id)
                    ->all();

            $selectedIds = array_values(array_intersect($selectedIds, $allowedIds));

            if ($existingRole !== null) {
                $hiddenExistingIds = $existingRole->permissions()
                    ->whereNotIn('permissions.id', $allowedIds === [] ? [0] : $allowedIds)
                    ->pluck('permissions.id')
                    ->map(fn ($id): int => (int) $id)
                    ->all();

                $selectedIds = array_values(array_unique([...$selectedIds, ...$hiddenExistingIds]));
            }
        }

        return $selectedIds;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')
                    ->label(__('system.role.fields.name'))
                    ->searchable()
                    ->sortable(),
                TextColumn::make('slug')
                    ->label(__('system.role.fields.slug_short'))
                    ->badge(),
                IconColumn::make('is_system')
                    ->label(__('system.role.fields.is_system'))
                    ->boolean(),
                TextColumn::make('permissions_count')
                    ->label(__('system.role.fields.permissions_count'))
                    ->counts('permissions')
                    ->sortable(),
                TextColumn::make('users_count')
                    ->label(__('system.role.fields.users_count'))
                    ->counts('users')
                    ->sortable(),
            ])
            ->recordActions([
                EditAction::make(),
                static::configureDeleteAction(DeleteAction::make()),
            ]);
    }

    public static function configureDeleteAction(DeleteAction $action): DeleteAction
    {
        return $action
            ->requiresConfirmation()
            ->modalHeading(__('system.role.actions.delete_heading'))
            ->modalDescription(__('system.role.actions.delete_description'))
            ->before(function (DeleteAction $action, Role $record): void {
                if ($record->users()->exists()) {
                    Notification::make()
                        ->title(__('system.role.notifications.cannot_delete_title'))
                        ->body(__('system.role.notifications.cannot_delete_body'))
                        ->danger()
                        ->send();

                    $action->cancel();
                }
            })
            ->after(function (Role $record): void {
                /** @var User|null $actor */
                $actor = auth()->user();

                app(AuditLogger::class)->record(
                    action: 'role.deleted',
                    resourceType: Role::class,
                    resourceId: (string) $record->getKey(),
                    before: [
                        'name' => $record->name,
                        'slug' => $record->slug,
                    ],
                    actor: $actor,
                );
            });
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
