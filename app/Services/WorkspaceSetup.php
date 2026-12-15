<?php

namespace App\Services;

use App\Enums\ProjectStatus;
use App\Enums\WorkspaceRole;
use App\Models\Project;
use App\Models\ProjectSequence;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class WorkspaceSetup
{
    /**
     * @var list<array{name: string, color: string}>
     */
    public const CATEGORIES = [
        ['name' => 'Bug', 'color' => '#e5484d'],
        ['name' => 'Feature', 'color' => '#8e4ec6'],
        ['name' => 'Improvement', 'color' => '#30a46c'],
        ['name' => 'Task', 'color' => '#0091ff'],
        ['name' => 'Technical Debt', 'color' => '#f76b15'],
        ['name' => 'Documentation', 'color' => '#6e7781'],
        ['name' => 'Research', 'color' => '#12a594'],
        ['name' => 'Support', 'color' => '#f5a524'],
    ];

    /**
     * @var list<array{name: string, category: string, color: string}>
     */
    public const STATUSES = [
        ['name' => 'Backlog', 'category' => 'backlog', 'color' => '#8b8b8b'],
        ['name' => 'Todo', 'category' => 'unstarted', 'color' => '#6e7781'],
        ['name' => 'In Progress', 'category' => 'started', 'color' => '#f5a524'],
        ['name' => 'In Review', 'category' => 'started', 'color' => '#5e6ad2'],
        ['name' => 'Blocked', 'category' => 'started', 'color' => '#e5484d'],
        ['name' => 'Done', 'category' => 'completed', 'color' => '#30a46c'],
        ['name' => 'Cancelled', 'category' => 'cancelled', 'color' => '#8b8b8b'],
    ];

    public function workspace(string $name): Workspace
    {
        $slug = Str::slug($name) ?: 'workspace';
        $base = $slug;
        $i = 2;
        while (Workspace::query()->where('slug', $slug)->exists()) {
            $slug = $base.'-'.$i;
            $i++;
        }

        $workspace = Workspace::query()->create([
            'name' => $name,
            'slug' => $slug,
        ]);

        $this->seedDefaults($workspace);

        return $workspace;
    }

    public function seedDefaults(Workspace $workspace): void
    {
        foreach (self::STATUSES as $index => $status) {
            $workspace->statuses()->firstOrCreate(
                ['name' => $status['name']],
                [
                    'category' => $status['category'],
                    'color' => $status['color'],
                    'position' => ($index + 1) * 10,
                ],
            );
        }

        foreach (self::CATEGORIES as $index => $category) {
            $workspace->categories()->firstOrCreate(
                ['name' => $category['name']],
                ['color' => $category['color'], 'position' => $index + 1],
            );
        }
    }

    public function addMember(Workspace $workspace, User $user, WorkspaceRole $role): void
    {
        $workspace->members()->syncWithoutDetaching([
            $user->id => ['role' => $role->value],
        ]);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function createProject(Workspace $workspace, array $attributes, ?User $lead = null): Project
    {
        return DB::transaction(function () use ($workspace, $attributes, $lead) {
            $project = $workspace->projects()->create([
                'name' => $attributes['name'],
                'prefix' => strtoupper($attributes['prefix']),
                'description' => $attributes['description'] ?? null,
                'icon' => $attributes['icon'] ?? '•',
                'color' => $attributes['color'] ?? '#5e6ad2',
                'status' => $attributes['status'] ?? ProjectStatus::Active->value,
                'lead_id' => $lead?->id ?? ($attributes['lead_id'] ?? null),
                'start_date' => $attributes['start_date'] ?? null,
                'target_date' => $attributes['target_date'] ?? null,
                'trello_board_id' => $attributes['trello_board_id'] ?? null,
                'trello_url' => $attributes['trello_url'] ?? null,
            ]);

            ProjectSequence::query()->create([
                'project_id' => $project->id,
                'next_number' => 1,
            ]);

            $memberIds = $attributes['member_ids'] ?? [];
            if ($project->lead_id) {
                $memberIds[] = $project->lead_id;
            }
            if ($memberIds) {
                $project->members()->sync(array_values(array_unique($memberIds)));
            }

            return $project;
        });
    }
}
