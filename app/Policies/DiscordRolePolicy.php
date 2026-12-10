<?php

namespace App\Policies;

use App\Models\DiscordRole;
use App\Models\User;

class DiscordRolePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermission('channels.view')
            || $user->hasPermission('channels.manage')
            || $user->hasPermission('partners.view')
            || $user->hasPermission('partners.manage');
    }

    public function view(User $user, DiscordRole $role): bool
    {
        return $this->viewAny($user);
    }

    public function create(User $user): bool
    {
        return $user->hasPermission('channels.manage') || $user->hasPermission('partners.manage');
    }

    public function update(User $user, DiscordRole $role): bool
    {
        if ($role->is_managed) {
            return false;
        }

        return $user->hasPermission('channels.manage') || $user->hasPermission('partners.manage');
    }

    public function delete(User $user, DiscordRole $role): bool
    {
        if ($role->is_managed) {
            return false;
        }

        return $user->hasPermission('channels.manage') || $user->hasPermission('partners.manage');
    }
}
