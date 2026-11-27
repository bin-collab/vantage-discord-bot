<?php

namespace App\Policies;

use App\Models\MonthlyReport;
use App\Models\User;

class MonthlyReportPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermission('analytics.view');
    }

    public function view(User $user, MonthlyReport $report): bool
    {
        return $user->hasPermission('analytics.view');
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
