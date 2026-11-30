<?php

namespace App\Filament\Resources\Roles\Pages;

use App\Filament\Resources\Roles\RoleResource;
use App\Models\Role;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;

class EditRole extends EditRecord
{
    protected static string $resource = RoleResource::class;

    protected function getHeaderActions(): array
    {
        return [
            RoleResource::configureDeleteAction(DeleteAction::make()),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeFill(array $data): array
    {
        /** @var Role $role */
        $role = $this->getRecord();

        return RoleResource::hydrateGroupedPermissions($role, $data);
    }

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        /** @var Role $role */
        $role = $record;
        /** @var User|null $actor */
        $actor = auth()->user();

        $beforePermissions = $role->permissions()->pluck('slug')->all();
        $permissionIds = RoleResource::extractSelectedPermissionIds($data, $actor, $role);

        $role->update($data);
        $role->permissions()->sync($permissionIds);

        app(AuditLogger::class)->record(
            action: 'role.updated',
            resourceType: Role::class,
            resourceId: (string) $role->getKey(),
            before: ['permissions' => $beforePermissions],
            after: ['permissions' => $role->permissions()->pluck('slug')->all()],
            actor: $actor,
        );

        return $role;
    }
}
