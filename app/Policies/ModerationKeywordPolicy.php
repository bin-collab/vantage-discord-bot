<?php

namespace App\Policies;

use App\Models\ModerationKeyword;
use App\Models\User;

class ModerationKeywordPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermission('moderation.view') || $user->hasPermission('moderation.manage');
    }

    public function view(User $user, ModerationKeyword $keyword): bool
    {
        return $this->viewAny($user);
    }

    public function create(User $user): bool
    {
        return $user->hasPermission('moderation.manage');
    }

    public function update(User $user, ModerationKeyword $keyword): bool
    {
        return $user->hasPermission('moderation.manage');
    }

    public function delete(User $user, ModerationKeyword $keyword): bool
    {
        return $user->hasPermission('moderation.manage');
    }
}
