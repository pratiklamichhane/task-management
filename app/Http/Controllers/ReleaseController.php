<?php

namespace App\Http\Controllers;

use App\Enums\ReleaseStatus;
use App\Enums\StatusCategory;
use App\Models\Issue;
use App\Models\Project;
use App\Models\Release;
use App\Services\ReleaseManager;
use App\Support\Payload;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class ReleaseController extends Controller
{
    public function index(Request $request)
    {
        $releases = Release::query()
            ->whereIn('project_id', $request->user()->projectIds())
            ->with('project')
            ->withCount('assignments')
            ->orderByDesc('target_date')
            ->get()
            ->map(function (Release $release) {
                $row = Payload::release($release);
                $row['issue_count'] = $release->assignments_count;

                return $row;
            });

        return inertia('Releases/Index', [
            'releases' => $releases,
            'projects' => Project::query()->whereIn('id', $request->user()->projectIds())->orderBy('name')->get(['id', 'name', 'prefix']),
            'can_create' => $request->user()->can('create', Release::class),
            'statuses' => collect(ReleaseStatus::cases())->map(fn (ReleaseStatus $status) => [
                'value' => $status->value,
                'label' => $status->label(),
            ]),
        ]);
    }

    public function store(Request $request, ReleaseManager $manager)
    {
        $this->authorize('create', Release::class);
        $data = $this->validated($request);
        $this->authorize('update', Project::query()->findOrFail($data['project_id']));
        $release = $manager->create($request->user(), $data);

        return redirect()->route('releases.show', $release);
    }

    public function show(Request $request, Release $release)
    {
        $this->authorize('view', $release);
        $release->load('project');
        $issues = Issue::query()
            ->whereHas('releaseIssue', fn ($query) => $query->where('release_id', $release->id))
            ->with(['status', 'project', 'category', 'assignee', 'labels'])
            ->withCount('comments')
            ->orderBy('number')
            ->get();

        $completed = $issues->filter(fn (Issue $issue) => $issue->status->category === StatusCategory::Completed);
        $remaining = $issues->reject(fn (Issue $issue) => in_array($issue->status->category, [StatusCategory::Completed, StatusCategory::Cancelled], true));
        $total = $issues->reject(fn (Issue $issue) => $issue->status->category === StatusCategory::Cancelled)->count();
        $done = $completed->count();

        return inertia('Releases/Show', [
            'release' => Payload::release($release),
            'progress' => $total === 0 ? 0 : (int) round($done / $total * 100),
            'completed' => $completed->map(fn (Issue $issue) => Payload::issue($issue))->values(),
            'remaining' => $remaining->map(fn (Issue $issue) => Payload::issue($issue))->values(),
            'by_category' => $completed->groupBy(fn (Issue $issue) => $issue->category?->name ?? 'Other')
                ->map(fn ($group, $name) => [
                    'name' => $name,
                    'issues' => $group->map(fn (Issue $issue) => Payload::issue($issue))->values(),
                ])->values(),
            'can_update' => $request->user()->can('update', $release),
            'statuses' => collect(ReleaseStatus::cases())->map(fn (ReleaseStatus $status) => [
                'value' => $status->value,
                'label' => $status->label(),
            ]),
        ]);
    }

    public function update(Request $request, Release $release, ReleaseManager $manager)
    {
        $this->authorize('update', $release);
        $manager->update($request->user(), $release, $this->validated($request, false));

        return back();
    }

    public function publish(Request $request, Release $release, ReleaseManager $manager)
    {
        $this->authorize('update', $release);
        $manager->publish($request->user(), $release);

        return back()->with('success', $release->version.' published. Issues were left on their current statuses.');
    }

    public function notes(Request $request, Release $release, ReleaseManager $manager)
    {
        $this->authorize('update', $release);
        $release->update(['notes' => $manager->notesFromCompleted($release)]);

        return back();
    }

    public function assign(Request $request, Issue $issue, ReleaseManager $manager)
    {
        $this->authorize('update', $issue);
        $data = $request->validate(['release_id' => ['nullable', 'integer']]);
        $release = isset($data['release_id']) ? Release::query()->findOrFail($data['release_id']) : null;
        if ($release) {
            $this->authorize('update', $release);
        }
        $manager->assign($request->user(), $issue, $release);

        return back();
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request, bool $creating = true): array
    {
        return $request->validate([
            'project_id' => [$creating ? 'required' : 'sometimes', 'integer'],
            'version' => [$creating ? 'required' : 'sometimes', 'string', 'max:40'],
            'description' => ['nullable', 'string'],
            'notes' => ['nullable', 'string'],
            'status' => ['nullable', Rule::in(ReleaseStatus::values())],
            'start_date' => ['nullable', 'date'],
            'target_date' => ['nullable', 'date'],
        ]);
    }
}
