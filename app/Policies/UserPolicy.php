<?php

namespace App\Policies;

use App\Models\User;

class UserPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermission('staff.view') || $user->hasPermission('staff.manage');
    }

    public function view(User $user, User $model): bool
    {
        if (! $this->viewAny($user)) {
            return false;
        }

        if ($model->isOwner() && ! $user->isOwner()) {
            return false;
        }

        return true;
    }

    public function create(User $user): bool
    {
        return $user->hasPermission('staff.manage');
    }

    public function update(User $user, User $model): bool
    {
        if (! $user->hasPermission('staff.manage')) {
            return false;
        }

        if ($model->isOwner() && ! $user->isOwner()) {
            return false;
        }

        return true;
    }

    public function delete(User $user, User $model): bool
    {
        if (! $user->hasPermission('staff.manage')) {
            return false;
        }

        if ($model->isOwner()) {
            return false;
        }

        return $user->getKey() !== $model->getKey();
    }
}
