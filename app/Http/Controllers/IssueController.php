<?php

namespace App\Http\Controllers;

use App\Enums\Priority;
use App\Enums\StatusCategory;
use App\Models\Issue;
use App\Models\IssueStatus;
use App\Models\Project;
use App\Models\Release;
use App\Services\IssueFilter;
use App\Services\IssueWriter;
use App\Support\Identifier;
use App\Support\Payload;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class IssueController extends Controller
{
    public function index(Request $request, IssueFilter $filter)
    {
        return $this->list($request, $filter, $request->route('preset'), null);
    }

    public function inbox(Request $request)
    {
        $user = $request->user();
        $noteId = $request->string('note')->toString();
        if ($noteId !== '') {
            $user->unreadNotifications()->whereKey($noteId)->update(['read_at' => now()]);
        }

        $notes = $user->notifications()->latest()->limit(50)->get()->map(function ($notification) {
            $url = (string) ($notification->data['url'] ?? '/');

            return [
                'id' => $notification->id,
                'title' => $notification->data['title'] ?? '',
                'body' => $notification->data['body'] ?? '',
                'url' => $url,
                'issue' => $this->issueKeyFromUrl($url),
                'read' => $notification->read_at !== null,
                'created_human' => $notification->created_at?->diffForHumans(),
            ];
        })->values();

        $requested = Identifier::parse($request->string('issue')->toString())['identifier'] ?? null;
        $first = $notes->first(fn (array $note) => $note['issue']);
        $identifier = $requested ?: ($first['issue'] ?? null);
        $detail = ['issue' => null, 'options' => null];
        if ($identifier) {
            $issue = Issue::query()->where('identifier', $identifier)->first();
            if ($issue && $user->can('view', $issue)) {
                $detail = $this->detail($request, $issue);
            }
        }

        return inertia('Inbox/Index', [
            'notes' => $notes,
            'issue' => $detail['issue'],
            'options' => $detail['options'],
            'selected' => $identifier,
            'opened' => $requested !== null,
        ]);
    }

    public function project(Request $request, Project $project, IssueFilter $filter)
    {
        $this->authorize('view', $project);

        return $this->list($request, $filter, null, $project);
    }

    public function board(Request $request, IssueFilter $filter)
    {
        $bound = $request->route('project');
        $project = $bound instanceof Project ? $bound : $this->projectFrom($request);
        if ($project) {
            $this->authorize('view', $project);
        }

        $issues = $filter->query($request, $request->user(), null, $project)
            ->orderBy('position')
            ->limit(400)
            ->get()
            ->map(fn (Issue $issue) => Payload::issue($issue));

        return inertia('Issues/Board', [
            'issues' => $issues,
            'statuses' => $this->statuses($request),
            'filters' => $request->query(),
            'project' => $project ? Payload::project($project->loadCount('issues')) : null,
            'meta' => $this->meta($request),
        ]);
    }

    public function byRelease(Request $request, IssueFilter $filter)
    {
        $issues = $filter->query($request, $request->user())
            ->with('releaseIssue.release')
            ->orderByDesc('updated_at')
            ->limit(400)
            ->get();

        $groups = $issues->groupBy(fn (Issue $issue) => $issue->releaseIssue?->release?->version ?? 'No release')
            ->map(fn ($group, $name) => [
                'name' => $name,
                'issues' => $group->map(fn (Issue $issue) => Payload::issue($issue))->values(),
            ])->values();

        return inertia('Issues/ByRelease', [
            'groups' => $groups,
            'filters' => $request->query(),
            'meta' => $this->meta($request),
        ]);
    }

    public function show(Request $request, Issue $issue)
    {
        $this->authorize('view', $issue);

        return inertia('Issues/Show', $this->detail($request, $issue));
    }

    /**
     * @return array{issue: array<string, mixed>, options: array<string, mixed>}
     */
    private function detail(Request $request, Issue $issue): array
    {
        $issue->load([
            'status', 'project', 'category', 'assignee', 'reporter', 'labels',
            'parent', 'children.status',
            'relations.related', 'incomingRelations.issue',
            'releaseIssue.release',
            'checklists.items',
            'attachments',
            'comments.user',
            'workspace.members',
        ]);
        $issue->setRelation(
            'activities',
            $issue->activities()->with('user')->latest()->limit(80)->get()->sortBy('created_at')->values(),
        );

        return [
            'issue' => Payload::issueDetail($issue, $request->user()),
            'options' => $this->options($request, $issue->project),
        ];
    }

    private function issueKeyFromUrl(string $url): ?string
    {
        if (! preg_match('~/issues/([^/?#]+)~', $url, $match)) {
            return null;
        }

        return Identifier::parse(urldecode($match[1]))['identifier'] ?? null;
    }

    public function store(Request $request, IssueWriter $writer)
    {
        $data = $request->validate([
            'project_id' => ['required', 'integer'],
            'title' => ['required', 'string', 'max:240'],
            'description' => ['nullable', 'string'],
            'status_id' => ['required', 'integer'],
            'priority' => ['nullable', Rule::in(Priority::values())],
            'category_id' => ['nullable', 'integer'],
            'assignee_id' => ['nullable', 'integer'],
            'due_date' => ['nullable', 'date'],
            'label_ids' => ['nullable', 'array'],
            'label_ids.*' => ['integer'],
        ]);

        $project = Project::query()->findOrFail($data['project_id']);
        $this->authorize('create', [Issue::class, $project]);
        $issue = $writer->create($request->user(), $data);

        return redirect()->route('issues.show', $issue);
    }

    public function update(Request $request, Issue $issue, IssueWriter $writer)
    {
        $this->authorize('update', $issue);
        $data = $request->validate([
            'title' => ['sometimes', 'string', 'max:240'],
            'description' => ['sometimes', 'nullable', 'string'],
            'status_id' => ['sometimes', 'integer'],
            'priority' => ['sometimes', Rule::in(Priority::values())],
            'category_id' => ['sometimes', 'nullable', 'integer'],
            'assignee_id' => ['sometimes', 'nullable', 'integer'],
            'due_date' => ['sometimes', 'nullable', 'date'],
            'parent_id' => ['sometimes', 'nullable', 'integer'],
            'parent_identifier' => ['sometimes', 'nullable', 'string'],
            'project_id' => ['sometimes', 'integer'],
            'label_ids' => ['sometimes', 'array'],
            'label_ids.*' => ['integer'],
            'position' => ['sometimes', 'numeric'],
            'archived' => ['sometimes', 'boolean'],
        ]);

        if (array_key_exists('parent_identifier', $data)) {
            if ($data['parent_identifier']) {
                $parent = Issue::query()->where('identifier', strtoupper($data['parent_identifier']))->first();
                abort_unless($parent, 422, 'Unknown parent issue.');
                $data['parent_id'] = $parent->id;
            } else {
                $data['parent_id'] = null;
            }
            unset($data['parent_identifier']);
        }

        if (isset($data['project_id'])) {
            $this->authorize('create', [Issue::class, Project::query()->findOrFail($data['project_id'])]);
        }

        $writer->update($request->user(), $issue, $data);

        return back();
    }

    public function destroy(Request $request, Issue $issue, IssueWriter $writer)
    {
        $this->authorize('delete', $issue);
        $writer->delete($request->user(), $issue);

        return redirect()->route('issues.index');
    }

    private function list(Request $request, IssueFilter $filter, ?string $preset, ?Project $project)
    {
        $page = $filter->query($request, $request->user(), $preset, $project)
            ->paginate(40)
            ->withQueryString();

        return inertia('Issues/Index', [
            'title' => $project?->name ?? match ($preset) {
                'inbox' => 'Inbox',
                'mine' => 'My issues',
                default => 'Issues',
            },
            'preset' => $preset,
            'project' => $project ? Payload::project($project->load(['lead', 'members'])->loadCount('issues')) : null,
            'issues' => [
                'data' => $page->getCollection()->map(fn (Issue $issue) => Payload::issue($issue))->values(),
                'prev' => $page->previousPageUrl(),
                'next' => $page->nextPageUrl(),
                'total' => $page->total(),
            ],
            'filters' => $request->query(),
            'meta' => $this->meta($request),
            'statuses' => $this->statuses($request),
        ]);
    }

    private function projectFrom(Request $request): ?Project
    {
        if (! $request->filled('project')) {
            return null;
        }

        return Project::query()->find($request->integer('project'));
    }

    private function statuses(Request $request)
    {
        return IssueStatus::query()
            ->where('workspace_id', $request->user()->workspace()->id)
            ->orderBy('position')
            ->get(['id', 'name', 'color', 'category']);
    }

    private function meta(Request $request): array
    {
        $workspace = $request->user()->workspace();

        return [
            'projects' => $workspace->projects()->orderBy('name')->get(['id', 'name', 'prefix', 'color', 'icon']),
            'members' => $workspace->members()->orderBy('name')->get(['users.id', 'name', 'username']),
            'labels' => $workspace->labels()->orderBy('name')->get(['id', 'name', 'color']),
            'categories' => $workspace->categories()->orderBy('position')->get(['id', 'name', 'color']),
            'releases' => Release::query()->whereIn('project_id', $request->user()->projectIds())->orderBy('version')->get(['id', 'version', 'project_id']),
            'priorities' => collect(Priority::cases())->map(fn (Priority $priority) => [
                'value' => $priority->value,
                'label' => $priority->label(),
            ])->values(),
            'closed' => [StatusCategory::Completed->value, StatusCategory::Cancelled->value],
        ];
    }

    private function options(Request $request, Project $project): array
    {
        $meta = $this->meta($request);
        $meta['statuses'] = $this->statuses($request);
        $meta['project_releases'] = $project->releases()->get(['id', 'version', 'status']);

        return $meta;
    }
}
