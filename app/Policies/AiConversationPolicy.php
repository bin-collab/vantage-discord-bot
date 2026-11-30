<?php

namespace App\Policies;

use App\Models\AiConversation;
use App\Models\User;

class AiConversationPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermission('ai.view') || $user->hasPermission('ai.manage');
    }

    public function view(User $user, AiConversation $conversation): bool
    {
        return $this->viewAny($user);
    }

    public function create(User $user): bool
    {
        return false;
    }

    public function update(User $user, AiConversation $conversation): bool
    {
        return false;
    }

    public function delete(User $user, AiConversation $conversation): bool
    {
        return false;
    }
}
