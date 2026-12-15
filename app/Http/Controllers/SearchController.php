<?php

namespace App\Http\Controllers;

use App\Models\Issue;
use App\Models\Label;
use App\Models\Project;
use App\Models\Release;
use App\Support\Identifier;
use Illuminate\Http\Request;

class SearchController extends Controller
{
    public function __invoke(Request $request)
    {
        $term = trim((string) $request->query('q', ''));
        $except = strtoupper(trim((string) $request->query('except', '')));
        $user = $request->user();
        $workspace = $user->workspace();
        if (! $workspace) {
            return response()->json(['issues' => [], 'projects' => [], 'releases' => [], 'labels' => [], 'members' => []]);
        }

        $like = '%'.addcslashes($term, '%_\\').'%';
        $parsed = $term === '' ? null : Identifier::parse($term);

        $issues = Issue::query()
            ->visibleTo($user)
            ->with('project:id,prefix,color')
            ->when($except !== '', fn ($query) => $query->where('identifier', '!=', $except))
            ->when($term !== '', function ($query) use ($like, $parsed) {
                $query->where(function ($inner) use ($like, $parsed) {
                    $inner->where('identifier', 'like', $like)
                        ->orWhere('title', 'like', $like)
                        ->orWhere('description', 'like', $like);
                    if ($parsed) {
                        $inner->orWhere('identifier', 'like', $parsed['identifier'].'%');
                    }
                });
            })
            ->orderByDesc('updated_at')
            ->limit(12)
            ->get()
            ->map(fn (Issue $issue) => [
                'identifier' => $issue->identifier,
                'title' => $issue->title,
                'prefix' => $issue->project?->prefix,
            ]);

        if ($term === '') {
            return response()->json([
                'issues' => $issues,
                'projects' => [],
                'releases' => [],
                'labels' => [],
                'members' => [],
            ]);
        }

        return response()->json([
            'issues' => $issues,
            'projects' => Project::query()->whereIn('id', $user->projectIds())
                ->where(fn ($query) => $query->where('name', 'like', $like)->orWhere('prefix', 'like', $like))
                ->limit(5)->get(['name', 'prefix', 'color']),
            'releases' => Release::query()->whereIn('project_id', $user->projectIds())
                ->where('version', 'like', $like)->limit(5)->get(['id', 'version']),
            'labels' => Label::query()->where('workspace_id', $workspace->id)
                ->where('name', 'like', $like)->limit(5)->get(['id', 'name', 'color']),
            'members' => $workspace->members()
                ->where(fn ($query) => $query->where('users.name', 'like', $like)->orWhere('users.username', 'like', $like))
                ->limit(5)->get(['users.id', 'users.name', 'users.username']),
        ]);
    }
}
