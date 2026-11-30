<?php

namespace App\Filament\Resources\Roles\Pages;

use App\Filament\Resources\Roles\RoleResource;
use App\Models\Role;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;

class CreateRole extends CreateRecord
{
    protected static string $resource = RoleResource::class;

    protected function handleRecordCreation(array $data): Model
    {
        /** @var User|null $actor */
        $actor = auth()->user();
        $permissionIds = RoleResource::extractSelectedPermissionIds($data, $actor);

        /** @var Role $role */
        $role = static::getModel()::query()->create($data);
        $role->permissions()->sync($permissionIds);

        app(AuditLogger::class)->record(
            action: 'role.created',
            resourceType: Role::class,
            resourceId: (string) $role->getKey(),
            after: [
                'name' => $role->name,
                'slug' => $role->slug,
                'permission_count' => count($permissionIds),
            ],
            actor: $actor,
        );

        return $role;
    }
}
