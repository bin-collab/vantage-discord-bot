<?php

namespace App\Policies;

use App\Models\DiscordChannel;
use App\Models\User;

class DiscordChannelPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermission('channels.view') || $user->hasPermission('channels.manage');
    }

    public function view(User $user, DiscordChannel $channel): bool
    {
        return $this->viewAny($user);
    }

    public function create(User $user): bool
    {
        return $user->hasPermission('channels.manage');
    }

    public function update(User $user, DiscordChannel $channel): bool
    {
        return $user->hasPermission('channels.manage');
    }

    public function delete(User $user, DiscordChannel $channel): bool
    {
        return $user->hasPermission('channels.manage');
    }
}
