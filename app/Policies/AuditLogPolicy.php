<?php

namespace App\Policies;

use App\Enums\StaffRole;
use App\Models\AuditLog;
use App\Models\Role;
use App\Models\User;

class AuditLogPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermission('audit.view');
    }

    public function view(User $user, AuditLog $auditLog): bool
    {
        if (! $this->viewAny($user)) {
            return false;
        }

        if (! $user->isOwner() && self::involvesOwner($auditLog)) {
            return false;
        }

        return true;
    }

    public static function involvesOwner(AuditLog $auditLog): bool
    {
        $ownerUserIds = User::query()
            ->whereHas('roles', fn ($q) => $q->where('slug', StaffRole::Owner->value))
            ->pluck('id')
            ->map(fn ($id): string => (string) $id)
            ->all();

        if ($auditLog->actor_type === 'user' && $auditLog->actor_id !== null && in_array((string) $auditLog->actor_id, $ownerUserIds, true)) {
            return true;
        }

        if ($auditLog->resource_type === User::class && $auditLog->resource_id !== null && in_array((string) $auditLog->resource_id, $ownerUserIds, true)) {
            return true;
        }

        if ($auditLog->resource_type === Role::class && $auditLog->resource_id !== null) {
            $ownerRoleId = Role::query()->where('slug', StaffRole::Owner->value)->value('id');
            if ($ownerRoleId !== null && (string) $auditLog->resource_id === (string) $ownerRoleId) {
                return true;
            }
        }

        return false;
    }

    public function create(User $user): bool
    {
        return false;
    }

    public function update(User $user, AuditLog $auditLog): bool
    {
        return false;
    }

    public function delete(User $user, AuditLog $auditLog): bool
    {
        return false;
    }
}
