<?php

namespace App\Http\Controllers;

use App\Models\Activity;
use App\Support\Payload;
use Illuminate\Http\Request;

class ActivityController extends Controller
{
    public function index(Request $request)
    {
        $workspace = $request->user()->workspace();
        $page = Activity::query()
            ->where('workspace_id', $workspace->id)
            ->with(['user', 'issue.project'])
            ->latest()
            ->paginate(40);

        return inertia('Activity/Index', [
            'entries' => [
                'data' => $page->getCollection()->map(fn (Activity $entry) => [
                    'id' => $entry->id,
                    'body' => $entry->body,
                    'type' => $entry->type,
                    'created_human' => $entry->created_at?->diffForHumans(),
                    'created_at' => $entry->created_at?->toIso8601String(),
                    'user' => Payload::user($entry->user),
                    'issue' => $entry->issue ? [
                        'identifier' => $entry->issue->identifier,
                        'title' => $entry->issue->title,
                    ] : null,
                ])->values(),
                'prev' => $page->previousPageUrl(),
                'next' => $page->nextPageUrl(),
            ],
        ]);
    }
}
