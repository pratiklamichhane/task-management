<?php

namespace App\Policies;

use App\Models\Release;
use App\Models\User;

class ReleasePolicy
{
    public function view(User $user, Release $release): bool
    {
        $release->loadMissing('project');

        return $user->can('view', $release->project);
    }

    public function create(User $user): bool
    {
        return $user->isManager();
    }

    public function update(User $user, Release $release): bool
    {
        $release->loadMissing('project');

        return $user->can('update', $release->project);
    }
}
