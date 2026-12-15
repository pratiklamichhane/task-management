<?php

namespace App\Policies;

use App\Models\Issue;
use App\Models\Project;
use App\Models\User;

class IssuePolicy
{
    public function view(User $user, Issue $issue): bool
    {
        if ($user->workspace()?->id !== $issue->workspace_id) {
            return false;
        }

        return $user->isManager()
            || in_array($issue->project_id, $user->projectIds(), true)
            || $issue->assignee_id === $user->id
            || $issue->reporter_id === $user->id;
    }

    public function create(User $user, Project $project): bool
    {
        return $user->workspace()?->id === $project->workspace_id
            && ($user->isManager() || in_array($project->id, $user->projectIds(), true));
    }

    public function update(User $user, Issue $issue): bool
    {
        return $this->view($user, $issue);
    }

    public function delete(User $user, Issue $issue): bool
    {
        return $this->view($user, $issue) && $user->isManager();
    }
}
