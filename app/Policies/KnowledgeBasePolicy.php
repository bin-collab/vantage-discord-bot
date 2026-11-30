<?php

namespace App\Policies;

use App\Models\KnowledgeBase;
use App\Models\User;

class KnowledgeBasePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermission('ai.view') || $user->hasPermission('ai.manage');
    }

    public function view(User $user, KnowledgeBase $knowledgeBase): bool
    {
        return $this->viewAny($user);
    }

    public function create(User $user): bool
    {
        return $user->hasPermission('ai.manage');
    }

    public function update(User $user, KnowledgeBase $knowledgeBase): bool
    {
        return $user->hasPermission('ai.manage');
    }

    public function delete(User $user, KnowledgeBase $knowledgeBase): bool
    {
        return $user->hasPermission('ai.manage');
    }
}
