<?php

namespace App\Filament\Resources\Roles;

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

    protected static string|UnitEnum|null $navigationGroup = '系统设置与安全审计';

    protected static ?string $navigationLabel = '角色与权限';

    protected static ?string $modelLabel = '角色';

    protected static ?string $pluralModelLabel = '角色与权限';

    protected static ?int $navigationSort = 2;

    /**
     * Module definitions aligned with the admin navigation structure.
     *
     * @return array<string, array{label: string, description: string, groups: list<string>}>
     */
    public static function permissionModuleDefinitions(): array
    {
        return [
            'overview' => [
                'label' => '运营总览与 Bot 同步',
                'description' => '首页运营卡片与 Discord 实时同步管控',
                'groups' => ['dashboard', 'bot'],
            ],
            'partners' => [
                'label' => '合作伙伴管理',
                'description' => '伙伴成员档案、等级与身份组映射',
                'groups' => ['partners'],
            ],
            'channels' => [
                'label' => '社群与频道管理',
                'description' => '频道结构镜像与访问权限下发',
                'groups' => ['channels'],
            ],
            'moderation' => [
                'label' => '风控与合规管理',
                'description' => '风控拦截规则、人工复核与高风险合规案件隔离',
                'groups' => ['moderation', 'compliance'],
            ],
            'ai' => [
                'label' => 'AI 助理与 FAQ',
                'description' => '内部知识库维护、AI 模型配置与问答记录',
                'groups' => ['ai'],
            ],
            'tickets' => [
                'label' => '工单管理',
                'description' => '客服工单处理、分配与 Discord 线程回复',
                'groups' => ['tickets'],
            ],
            'content' => [
                'label' => '内容与活动运营',
                'description' => '消息模板、定时公告排程与 Webinar 研讨会',
                'groups' => ['content'],
            ],
            'analytics' => [
                'label' => '数据报表',
                'description' => '每日活跃明细、月度运营报告与文件导出',
                'groups' => ['analytics'],
            ],
            'security' => [
                'label' => '系统设置与安全审计',
                'description' => '员工账号管理、角色权限矩阵与不可篡改审计日志',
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
                        ->selectAllAction(fn ($action) => $action->label('全选本模块'))
                        ->deselectAllAction(fn ($action) => $action->label('取消全选'))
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
                Section::make('角色信息')
                    ->columns(2)
                    ->columnSpanFull()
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
                            ->dehydrated(fn (?Role $record): bool => ! ($record?->is_system ?? false))
                            ->maxLength(64),
                        Textarea::make('description')
                            ->label('职责说明')
                            ->columnSpanFull()
                            ->rows(2),
                    ]),
                Section::make('权限分配（按功能模块分组）')
                    ->description(
                        $isOwner
                            ? '各模块按「查看 / 管理」顺序分组，可按模块一键全选；系统最高权限角色 Owner 受锁定保护。'
                            : '各模块按「查看 / 管理」顺序分组，可按模块一键全选。',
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
                static::configureDeleteAction(DeleteAction::make()),
            ]);
    }

    public static function configureDeleteAction(DeleteAction $action): DeleteAction
    {
        return $action
            ->requiresConfirmation()
            ->modalHeading('删除角色')
            ->modalDescription('删除后不可恢复；仅可删除当前未绑定任何员工的角色。')
            ->before(function (DeleteAction $action, Role $record): void {
                if ($record->users()->exists()) {
                    Notification::make()
                        ->title('无法删除角色')
                        ->body('该角色下仍有绑定员工，请先在「员工账号」中调整相关员工的角色后再删除。')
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
