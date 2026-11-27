<?php

namespace App\Policies;

use App\Enums\StaffRole;
use App\Models\Role;
use App\Models\User;

class RolePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermission('roles.view') || $user->hasPermission('staff.manage');
    }

    public function view(User $user, Role $role): bool
    {
        return $this->viewAny($user);
    }

    public function create(User $user): bool
    {
        return $user->isOwner();
    }

    public function update(User $user, Role $role): bool
    {
        if ($role->slug === StaffRole::Owner->value) {
            return false;
        }

        return $user->isOwner();
    }

    public function delete(User $user, Role $role): bool
    {
        if ($role->is_system) {
            return false;
        }

        return $user->isOwner();
    }
}
