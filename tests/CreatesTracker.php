<?php

namespace Tests;

use App\Enums\WorkspaceRole;
use App\Models\IssueStatus;
use App\Models\Project;
use App\Models\User;
use App\Models\Workspace;
use App\Services\WorkspaceSetup;

trait CreatesTracker
{
    /**
     * @return array{workspace: Workspace, admin: User, member: User, project: Project, status: IssueStatus}
     */
    protected function tracker(): array
    {
        $setup = app(WorkspaceSetup::class);
        $workspace = $setup->workspace('Workspace');
        $admin = User::factory()->create([
            'name' => 'Ada Admin',
            'email' => 'admin@localhost',
            'username' => 'admin',
        ]);
        $member = User::factory()->create([
            'name' => 'Mo Member',
            'email' => 'member@localhost',
            'username' => 'member',
        ]);
        $setup->addMember($workspace, $admin, WorkspaceRole::Admin);
        $setup->addMember($workspace, $member, WorkspaceRole::Member);
        $project = $setup->createProject($workspace, [
            'name' => 'Bug Tracking',
            'prefix' => 'BT',
            'member_ids' => [$member->id],
        ], $admin);
        $status = IssueStatus::query()->where('workspace_id', $workspace->id)->where('name', 'Todo')->firstOrFail();

        return compact('workspace', 'admin', 'member', 'project', 'status');
    }
}
