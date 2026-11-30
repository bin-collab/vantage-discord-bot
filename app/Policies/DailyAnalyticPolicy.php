<?php

namespace App\Policies;

use App\Models\DailyAnalytic;
use App\Models\User;

class DailyAnalyticPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermission('analytics.view') || $user->hasPermission('analytics.export');
    }

    public function view(User $user, DailyAnalytic $analytic): bool
    {
        return $this->viewAny($user);
    }

    public function create(User $user): bool
    {
        return false;
    }

    public function update(User $user, DailyAnalytic $analytic): bool
    {
        return false;
    }

    public function delete(User $user, DailyAnalytic $analytic): bool
    {
        return false;
    }
}
