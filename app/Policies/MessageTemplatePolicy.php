<?php

namespace App\Policies;

use App\Models\MessageTemplate;
use App\Models\User;

class MessageTemplatePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermission('content.view') || $user->hasPermission('content.manage');
    }

    public function view(User $user, MessageTemplate $template): bool
    {
        return $this->viewAny($user);
    }

    public function create(User $user): bool
    {
        return $user->hasPermission('content.manage');
    }

    public function update(User $user, MessageTemplate $template): bool
    {
        return $user->hasPermission('content.manage');
    }

    public function delete(User $user, MessageTemplate $template): bool
    {
        return $user->hasPermission('content.manage');
    }
}
