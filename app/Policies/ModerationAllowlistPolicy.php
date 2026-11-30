<?php

namespace App\Policies;

use App\Models\ModerationAllowlist;
use App\Models\User;

class ModerationAllowlistPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermission('moderation.view') || $user->hasPermission('moderation.manage');
    }

    public function view(User $user, ModerationAllowlist $allowlist): bool
    {
        return $this->viewAny($user);
    }

    public function create(User $user): bool
    {
        return $user->hasPermission('moderation.manage');
    }

    public function update(User $user, ModerationAllowlist $allowlist): bool
    {
        return $user->hasPermission('moderation.manage');
    }

    public function delete(User $user, ModerationAllowlist $allowlist): bool
    {
        return $user->hasPermission('moderation.manage');
    }
}
