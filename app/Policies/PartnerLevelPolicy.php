<?php

namespace App\Policies;

use App\Models\PartnerLevel;
use App\Models\User;

class PartnerLevelPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermission('partners.view') || $user->hasPermission('partners.manage');
    }

    public function view(User $user, PartnerLevel $partnerLevel): bool
    {
        return $this->viewAny($user);
    }

    public function create(User $user): bool
    {
        return $user->hasPermission('partners.manage');
    }

    public function update(User $user, PartnerLevel $partnerLevel): bool
    {
        return $user->hasPermission('partners.manage');
    }

    public function delete(User $user, PartnerLevel $partnerLevel): bool
    {
        return $user->hasPermission('partners.manage');
    }
}
