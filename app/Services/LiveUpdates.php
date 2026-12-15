<?php

namespace App\Services;

use App\Events\WorkspaceEvent;
use App\Models\Issue;
use App\Models\Release;
use App\Models\User;
use Throwable;

class LiveUpdates
{
    /**
     * Real-time delivery is optional. A down Reverb process must not fail the HTTP request.
     *
     * @param  array<string, mixed>  $payload
     */
    public function send(int $workspaceId, int $actorId, string $kind, array $payload): void
    {
        try {
            broadcast(new WorkspaceEvent($workspaceId, $actorId, $kind, $payload))->toOthers();
        } catch (Throwable $e) {
            report($e);
        }
    }

    public function issue(?User $actor, Issue $issue, string $kind): void
    {
        $this->send($issue->workspace_id, $actor?->id ?? 0, $kind, [
            'id' => $issue->id,
            'identifier' => $issue->identifier,
            'title' => $issue->title,
            'status_id' => $issue->status_id,
            'priority' => $issue->priority->value,
            'assignee_id' => $issue->assignee_id,
            'project_id' => $issue->project_id,
        ]);
    }

    public function release(?User $actor, Release $release, string $kind): void
    {
        $release->loadMissing('project');

        $this->send($release->project->workspace_id, $actor?->id ?? 0, $kind, [
            'id' => $release->id,
            'version' => $release->version,
            'project_id' => $release->project_id,
            'status' => $release->status->value,
        ]);
    }
}
