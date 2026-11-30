<?php

namespace App\Policies;

use App\Models\MonthlyReport;
use App\Models\User;

class MonthlyReportPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermission('analytics.view') || $user->hasPermission('analytics.export');
    }

    public function view(User $user, MonthlyReport $report): bool
    {
        return $this->viewAny($user);
    }

    public function create(User $user): bool
    {
        return false;
    }

    public function update(User $user, MonthlyReport $report): bool
    {
        return false;
    }

    public function delete(User $user, MonthlyReport $report): bool
    {
        return false;
    }
}
