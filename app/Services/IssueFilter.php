<?php

namespace App\Services;

use App\Models\Issue;
use App\Models\Project;
use App\Models\User;
use App\Support\Identifier;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

class IssueFilter
{
    public function query(Request $request, User $user, ?string $preset = null, ?Project $project = null): Builder
    {
        $query = Issue::query()
            ->visibleTo($user)
            ->with(['status', 'project', 'category', 'assignee', 'labels'])
            ->withCount('comments');

        if ($project) {
            $query->where('project_id', $project->id);
        } elseif ($request->filled('project')) {
            $query->where('project_id', $request->integer('project'));
        }

        $assignee = $request->input('assignee');
        if (in_array($preset, ['inbox', 'mine'], true) || $assignee === 'me') {
            $query->where('assignee_id', $user->id);
        } elseif ($request->filled('assignee')) {
            $query->where('assignee_id', $request->integer('assignee'));
        }

        if ($preset === 'inbox') {
            $query->notDone();
        }

        if (! $request->boolean('archived')) {
            $query->whereNull('archived_at');
        }

        if ($request->filled('status')) {
            $query->where('status_id', $request->integer('status'));
        }
        if ($request->filled('priority')) {
            $query->where('priority', $request->string('priority'));
        }
        if ($request->filled('category')) {
            $query->where('category_id', $request->integer('category'));
        }
        if ($request->filled('creator')) {
            $query->where('reporter_id', $request->integer('creator'));
        }
        if ($request->filled('label')) {
            $query->whereHas('labels', fn (Builder $labels) => $labels->where('labels.id', $request->integer('label')));
        }
        if ($request->filled('release')) {
            $query->whereHas('releaseIssue', fn (Builder $link) => $link->where('release_id', $request->integer('release')));
        }

        if ($request->input('due') === 'overdue') {
            $query->whereNotNull('due_date')->whereDate('due_date', '<', today());
        } elseif ($request->input('due') === 'week') {
            $query->whereBetween('due_date', [today(), today()->addWeek()]);
        } elseif ($request->input('due') === 'none') {
            $query->whereNull('due_date');
        }

        $search = trim((string) $request->input('q', ''));
        if ($search !== '') {
            $parsed = Identifier::parse($search);
            if ($parsed) {
                $query->where('identifier', $parsed['identifier']);
            } else {
                $like = '%'.addcslashes($search, '%_\\').'%';
                $query->where(function (Builder $inner) use ($like) {
                    $inner->where('title', 'like', $like)
                        ->orWhere('description', 'like', $like)
                        ->orWhere('identifier', 'like', $like);
                });
            }
        }

        return $query;
    }
}
