<?php

namespace App\Policies;

use App\Models\ScheduledMessage;
use App\Models\User;

class ScheduledMessagePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermission('content.view') || $user->hasPermission('content.manage');
    }

    public function view(User $user, ScheduledMessage $message): bool
    {
        return $this->viewAny($user);
    }

    public function create(User $user): bool
    {
        return $user->hasPermission('content.manage');
    }

    public function update(User $user, ScheduledMessage $message): bool
    {
        return $user->hasPermission('content.manage');
    }

    public function delete(User $user, ScheduledMessage $message): bool
    {
        return $user->hasPermission('content.manage');
    }
}
