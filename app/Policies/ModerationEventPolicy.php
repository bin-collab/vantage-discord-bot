<?php

namespace App\Policies;

use App\Models\ModerationEvent;
use App\Models\User;

class ModerationEventPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermission('moderation.view')
            || $user->hasPermission('moderation.manage')
            || $user->hasPermission('compliance.view')
            || $user->hasPermission('compliance.manage');
    }

    public function view(User $user, ModerationEvent $event): bool
    {
        return $this->viewAny($user);
    }

    public function create(User $user): bool
    {
        return false;
    }

    public function update(User $user, ModerationEvent $event): bool
    {
        return $user->hasPermission('moderation.manage') || $user->hasPermission('compliance.manage');
    }

    public function delete(User $user, ModerationEvent $event): bool
    {
        return false;
    }
}
