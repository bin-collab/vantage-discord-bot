<?php

namespace App\Policies;

use App\Models\TicketCategory;
use App\Models\User;

class TicketCategoryPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermission('tickets.view') || $user->hasPermission('tickets.manage');
    }

    public function view(User $user, TicketCategory $category): bool
    {
        return $this->viewAny($user);
    }

    public function create(User $user): bool
    {
        return $user->hasPermission('tickets.manage');
    }

    public function update(User $user, TicketCategory $category): bool
    {
        return $user->hasPermission('tickets.manage');
    }

    public function delete(User $user, TicketCategory $category): bool
    {
        return false;
    }
}
