<?php

namespace App\Http\Controllers;

use App\Enums\ProjectStatus;
use App\Models\Project;
use App\Models\User;
use App\Services\WorkspaceSetup;
use App\Support\Payload;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class ProjectController extends Controller
{
    public function index(Request $request)
    {
        $projects = Project::query()
            ->whereIn('id', $request->user()->projectIds())
            ->with('lead')
            ->withCount('issues')
            ->orderBy('name')
            ->get()
            ->map(fn (Project $project) => Payload::project($project));

        return inertia('Projects/Index', [
            'projects' => $projects,
            'can_create' => $request->user()->can('create', Project::class),
            'members' => $request->user()->workspace()->members()->orderBy('name')->get(['users.id', 'name']),
        ]);
    }

    public function store(Request $request, WorkspaceSetup $setup)
    {
        $this->authorize('create', Project::class);
        $data = $this->validated($request);
        $lead = ! empty($data['lead_id']) ? User::query()->find($data['lead_id']) : null;
        $project = $setup->createProject($request->user()->workspace(), $data, $lead);

        return redirect()->route('projects.show', $project);
    }

    public function update(Request $request, Project $project)
    {
        $this->authorize('update', $project);
        $data = $this->validated($request, $project);
        $project->update(collect($data)->except('member_ids')->all());
        if (isset($data['member_ids'])) {
            $project->members()->sync($data['member_ids']);
        }

        return back();
    }

    public function destroy(Project $project)
    {
        $this->authorize('delete', $project);
        $project->delete();

        return redirect()->route('projects.index');
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request, ?Project $project = null): array
    {
        $workspaceId = $request->user()->workspace()->id;

        return $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'prefix' => [
                'required', 'string', 'alpha_num', 'min:2', 'max:10',
                Rule::unique('projects', 'prefix')->where('workspace_id', $workspaceId)->ignore($project?->id),
            ],
            'description' => ['nullable', 'string'],
            'icon' => ['nullable', 'string', 'max:8'],
            'color' => ['nullable', 'string', 'max:16'],
            'status' => ['nullable', Rule::in(ProjectStatus::values())],
            'lead_id' => ['nullable', 'integer'],
            'start_date' => ['nullable', 'date'],
            'target_date' => ['nullable', 'date'],
            'member_ids' => ['nullable', 'array'],
            'member_ids.*' => ['integer'],
        ]);
    }
}
