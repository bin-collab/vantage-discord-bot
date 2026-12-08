<?php

namespace App\Policies;

use App\Models\ModerationRuleType;
use App\Models\User;

class ModerationRuleTypePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermission('moderation.view') || $user->hasPermission('moderation.manage');
    }

    public function view(User $user, ModerationRuleType $ruleType): bool
    {
        return $this->viewAny($user);
    }

    public function create(User $user): bool
    {
        return $user->hasPermission('moderation.manage');
    }

    public function update(User $user, ModerationRuleType $ruleType): bool
    {
        return $user->hasPermission('moderation.manage');
    }

    public function delete(User $user, ModerationRuleType $ruleType): bool
    {
        return $user->hasPermission('moderation.manage');
    }
}
