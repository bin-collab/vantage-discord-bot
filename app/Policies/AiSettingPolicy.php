<?php

namespace App\Policies;

use App\Models\AiSetting;
use App\Models\User;

class AiSettingPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermission('ai.manage');
    }

    public function view(User $user, AiSetting $setting): bool
    {
        return $user->hasPermission('ai.manage');
    }

    public function create(User $user): bool
    {
        return false;
    }

    public function update(User $user, AiSetting $setting): bool
    {
        return $user->hasPermission('ai.manage');
    }

    public function delete(User $user, AiSetting $setting): bool
    {
        return false;
    }
}
