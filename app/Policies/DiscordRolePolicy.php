<?php

namespace App\Policies;

use App\Models\DiscordRole;
use App\Models\User;

class DiscordRolePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermission('channels.view') || $user->hasPermission('partners.view');
    }

    public function view(User $user, DiscordRole $role): bool
    {
        return $this->viewAny($user);
    }

    public function create(User $user): bool
    {
        return false;
    }

    public function update(User $user, DiscordRole $role): bool
    {
        return false;
    }

    public function delete(User $user, DiscordRole $role): bool
    {
        return false;
    }
}
