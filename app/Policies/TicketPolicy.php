<?php

namespace App\Policies;

use App\Models\Ticket;
use App\Models\User;

class TicketPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermission('tickets.view')
            || $user->hasPermission('tickets.manage')
            || $user->hasPermission('compliance.view')
            || $user->hasPermission('compliance.manage');
    }

    public function view(User $user, Ticket $ticket): bool
    {
        if ($ticket->category?->is_compliance_only) {
            return $user->hasPermission('compliance.view') || $user->hasPermission('compliance.manage');
        }

        return $user->hasPermission('tickets.view') || $user->hasPermission('tickets.manage');
    }

    public function create(User $user): bool
    {
        return $user->hasPermission('tickets.manage');
    }

    public function update(User $user, Ticket $ticket): bool
    {
        if ($ticket->category?->is_compliance_only) {
            return $user->hasPermission('compliance.manage');
        }

        return $user->hasPermission('tickets.manage');
    }

    public function delete(User $user, Ticket $ticket): bool
    {
        return false;
    }
}
