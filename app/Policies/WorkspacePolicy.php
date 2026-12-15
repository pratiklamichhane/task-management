<?php

namespace App\Policies;

use App\Models\User;
use App\Models\Workspace;

class WorkspacePolicy
{
    public function view(User $user, Workspace $workspace): bool
    {
        return $user->workspace()?->id === $workspace->id;
    }

    public function update(User $user, Workspace $workspace): bool
    {
        return $this->view($user, $workspace) && $user->isAdmin();
    }

    public function invite(User $user, Workspace $workspace): bool
    {
        return $this->view($user, $workspace) && $user->isManager();
    }
}
