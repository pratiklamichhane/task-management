<?php

namespace App\Services;

use App\Models\Activity;
use App\Models\Issue;
use App\Models\Release;
use App\Models\User;
use DateTimeInterface;

class ActivityLogger
{
    public function onIssue(
        ?User $actor,
        Issue $issue,
        string $type,
        string $body,
        array $meta = [],
        ?DateTimeInterface $at = null,
        ?string $trelloActionId = null,
    ): Activity {
        $activity = new Activity([
            'workspace_id' => $issue->workspace_id,
            'issue_id' => $issue->id,
            'user_id' => $actor?->id,
            'type' => $type,
            'body' => $body,
            'meta' => $meta ?: null,
            'trello_action_id' => $trelloActionId,
        ]);

        if ($at) {
            $activity->created_at = $at;
            $activity->updated_at = $at;
        }

        $activity->save();

        return $activity;
    }

    public function onRelease(
        ?User $actor,
        Release $release,
        string $type,
        string $body,
        array $meta = [],
    ): Activity {
        return Activity::query()->create([
            'workspace_id' => $release->project->workspace_id,
            'release_id' => $release->id,
            'user_id' => $actor?->id,
            'type' => $type,
            'body' => $body,
            'meta' => $meta ?: null,
        ]);
    }
}
