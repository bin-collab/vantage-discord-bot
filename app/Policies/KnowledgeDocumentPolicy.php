<?php

namespace App\Policies;

use App\Models\KnowledgeDocument;
use App\Models\User;

class KnowledgeDocumentPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermission('ai.view') || $user->hasPermission('ai.manage');
    }

    public function view(User $user, KnowledgeDocument $document): bool
    {
        return $this->viewAny($user);
    }

    public function create(User $user): bool
    {
        return $user->hasPermission('ai.manage');
    }

    public function update(User $user, KnowledgeDocument $document): bool
    {
        return $user->hasPermission('ai.manage');
    }

    public function delete(User $user, KnowledgeDocument $document): bool
    {
        return $user->hasPermission('ai.manage');
    }
}
