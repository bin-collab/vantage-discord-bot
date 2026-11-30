<?php

namespace App\Policies;

use App\Models\User;
use App\Models\Webinar;

class WebinarPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermission('content.view') || $user->hasPermission('content.manage');
    }

    public function view(User $user, Webinar $webinar): bool
    {
        return $this->viewAny($user);
    }

    public function create(User $user): bool
    {
        return $user->hasPermission('content.manage');
    }

    public function update(User $user, Webinar $webinar): bool
    {
        return $user->hasPermission('content.manage');
    }

    public function delete(User $user, Webinar $webinar): bool
    {
        return $user->hasPermission('content.manage');
    }
}
