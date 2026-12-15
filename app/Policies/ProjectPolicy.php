<?php

namespace App\Policies;

use App\Models\Project;
use App\Models\User;

class ProjectPolicy
{
    public function view(User $user, Project $project): bool
    {
        return $user->workspace()?->id === $project->workspace_id
            && ($user->isManager() || in_array($project->id, $user->projectIds(), true));
    }

    public function create(User $user): bool
    {
        return $user->isManager();
    }

    public function update(User $user, Project $project): bool
    {
        return $this->view($user, $project)
            && ($user->isManager() || $project->lead_id === $user->id);
    }

    public function delete(User $user, Project $project): bool
    {
        return $user->isAdmin() && $user->workspace()?->id === $project->workspace_id;
    }
}
