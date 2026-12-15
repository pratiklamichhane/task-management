<?php

namespace App\Http\Controllers;

use App\Enums\RelationType;
use App\Models\Issue;
use App\Models\IssueRelation;
use App\Services\ActivityLogger;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class RelationController extends Controller
{
    public function store(Request $request, Issue $issue, ActivityLogger $activity)
    {
        $this->authorize('update', $issue);
        $data = $request->validate([
            'identifier' => ['required', 'string'],
            'type' => ['required', Rule::in(RelationType::values())],
        ]);

        $related = Issue::query()->where('identifier', strtoupper($data['identifier']))->first();
        if (! $related || ! $request->user()->can('view', $related)) {
            throw ValidationException::withMessages(['identifier' => 'Issue not found.']);
        }
        if ($related->id === $issue->id) {
            throw ValidationException::withMessages(['identifier' => 'Choose a different issue.']);
        }

        $relation = IssueRelation::query()->firstOrCreate([
            'issue_id' => $issue->id,
            'related_issue_id' => $related->id,
            'type' => $data['type'],
        ], ['created_by' => $request->user()->id]);

        if ($relation->wasRecentlyCreated) {
            $activity->onIssue(
                $request->user(),
                $issue,
                'relation',
                $request->user()->name.' linked '.$issue->identifier.' '.$data['type'].' '.$related->identifier.'.',
            );
        }

        return back();
    }

    public function destroy(Request $request, IssueRelation $relation, ActivityLogger $activity)
    {
        $relation->loadMissing('issue', 'related');
        $this->authorize('update', $relation->issue);
        $related = $relation->related;
        $activity->onIssue(
            $request->user(),
            $relation->issue,
            'relation',
            $request->user()->name.' removed the link with '.($related?->identifier ?? 'an issue').'.',
        );
        $relation->delete();

        return back();
    }
}
