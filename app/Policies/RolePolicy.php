<?php

namespace App\Policies;

use App\Enums\StaffRole;
use App\Models\Role;
use App\Models\User;

class RolePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermission('roles.view')
            || $user->hasPermission('roles.manage')
            || $user->hasPermission('staff.manage');
    }

    public function view(User $user, Role $role): bool
    {
        if (! $this->viewAny($user)) {
            return false;
        }

        return $user->canDelegateRole($role);
    }

    public function create(User $user): bool
    {
        return $user->isOwner() || $user->hasPermission('roles.manage');
    }

    public function update(User $user, Role $role): bool
    {
        if ($role->slug === StaffRole::Owner->value) {
            return false;
        }

        if (! ($user->isOwner() || $user->hasPermission('roles.manage'))) {
            return false;
        }

        return $user->canDelegateRole($role);
    }

    public function delete(User $user, Role $role): bool
    {
        if ($role->slug === StaffRole::Owner->value) {
            return false;
        }

        if (! ($user->isOwner() || $user->hasPermission('roles.manage'))) {
            return false;
        }

        return $user->canDelegateRole($role);
    }
}
