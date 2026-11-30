<?php

namespace App\Policies;

use App\Models\ModerationRule;
use App\Models\User;

class ModerationRulePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermission('moderation.view') || $user->hasPermission('moderation.manage');
    }

    public function view(User $user, ModerationRule $rule): bool
    {
        return $this->viewAny($user);
    }

    public function create(User $user): bool
    {
        return $user->hasPermission('moderation.manage');
    }

    public function update(User $user, ModerationRule $rule): bool
    {
        return $user->hasPermission('moderation.manage');
    }

    public function delete(User $user, ModerationRule $rule): bool
    {
        return $user->hasPermission('moderation.manage');
    }
}
