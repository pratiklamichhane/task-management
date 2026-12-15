<?php

namespace App\Services;

use App\Enums\Priority;
use App\Models\Issue;
use App\Models\IssueIdentifier;
use App\Models\IssueStatus;
use App\Models\Project;
use App\Models\User;
use App\Notifications\TrackerNotification;
use App\Support\Identifier;
use DateTimeInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class IssueWriter
{
    public function __construct(
        private IssueSequencer $sequencer,
        private ActivityLogger $activity,
        private LiveUpdates $live,
        private AttachmentStore $attachments,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(User $actor, array $data, bool $silent = false, ?DateTimeInterface $at = null): Issue
    {
        return DB::transaction(function () use ($actor, $data, $silent, $at) {
            $project = Project::query()->findOrFail($data['project_id']);
            $this->assertStatus($project, (int) $data['status_id']);

            $number = $this->sequencer->next($project);
            $identifier = Identifier::format($project->prefix, $number);

            $issue = new Issue([
                'workspace_id' => $project->workspace_id,
                'project_id' => $project->id,
                'number' => $number,
                'identifier' => $identifier,
                'title' => $data['title'],
                'description' => $data['description'] ?? null,
                'status_id' => $data['status_id'],
                'priority' => $data['priority'] ?? Priority::None->value,
                'category_id' => $data['category_id'] ?? null,
                'assignee_id' => $data['assignee_id'] ?? null,
                'reporter_id' => array_key_exists('reporter_id', $data) ? $data['reporter_id'] : $actor->id,
                'parent_id' => $data['parent_id'] ?? null,
                'due_date' => $data['due_date'] ?? null,
                'position' => $data['position'] ?? microtime(true),
            ]);

            if ($at) {
                $issue->created_at = $at;
                $issue->updated_at = $data['updated_at'] ?? $at;
            }

            $issue->save();
            $this->attachments->claim($actor, $issue, $issue->description);

            if (! empty($data['label_ids'])) {
                $issue->labels()->sync($data['label_ids']);
            }

            if (! $silent) {
                $this->activity->onIssue($actor, $issue, 'created', $actor->name.' created '.$identifier.'.', at: $at);
                $this->notifyAssignment($actor, $issue);
                $this->live->issue($actor, $issue, 'issue.created');
            }

            return $issue;
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(User $actor, Issue $issue, array $data, bool $silent = false, ?DateTimeInterface $at = null): Issue
    {
        return DB::transaction(function () use ($actor, $issue, $data, $silent, $at) {
            $issue->loadMissing('status', 'assignee', 'category', 'project');
            $sentences = [];

            if (array_key_exists('title', $data) && $data['title'] !== $issue->title) {
                $sentences[] = [$actor->name.' changed the title.', 'title'];
                $issue->title = $data['title'];
            }

            if (array_key_exists('description', $data) && ($data['description'] ?: null) !== $issue->description) {
                $sentences[] = [$actor->name.' updated the description.', 'description'];
                $issue->description = $data['description'] ?: null;
                $this->attachments->claim($actor, $issue, $issue->description);
            }

            if (array_key_exists('status_id', $data) && (int) $data['status_id'] !== (int) $issue->status_id) {
                $next = $this->assertStatus($issue->project, (int) $data['status_id']);
                $sentences[] = [$actor->name.' changed status from '.$issue->status->name.' to '.$next->name.'.', 'status'];
                $issue->status_id = $next->id;
            }

            if (array_key_exists('priority', $data) && $data['priority'] !== $issue->priority->value) {
                $next = Priority::from($data['priority']);
                $sentences[] = [$actor->name.' changed priority from '.$issue->priority->label().' to '.$next->label().'.', 'priority'];
                $issue->priority = $next;
            }

            if (array_key_exists('category_id', $data) && (int) ($data['category_id'] ?: 0) !== (int) ($issue->category_id ?: 0)) {
                $from = $issue->category?->name ?? 'None';
                $issue->category_id = $data['category_id'] ?: null;
                $issue->load('category');
                $to = $issue->category?->name ?? 'None';
                $sentences[] = [$actor->name.' changed category from '.$from.' to '.$to.'.', 'category'];
            }

            if (array_key_exists('assignee_id', $data) && (int) ($data['assignee_id'] ?: 0) !== (int) ($issue->assignee_id ?: 0)) {
                $from = $issue->assignee?->name ?? 'Unassigned';
                $issue->assignee_id = $data['assignee_id'] ?: null;
                $issue->unsetRelation('assignee');
                $issue->load('assignee');
                $to = $issue->assignee?->name ?? 'Unassigned';
                $sentences[] = [$actor->name.' changed assignee from '.$from.' to '.$to.'.', 'assignee'];
            }

            if (array_key_exists('due_date', $data)) {
                $next = $data['due_date'] ?: null;
                $current = $issue->due_date?->toDateString();
                if ($next !== $current) {
                    $sentences[] = [$actor->name.' changed the due date'.($next ? ' to '.$next : '.'), 'due'];
                    if (! $next) {
                        $sentences[array_key_last($sentences)][0] = $actor->name.' cleared the due date.';
                    }
                    $issue->due_date = $next;
                }
            }

            if (array_key_exists('parent_id', $data)) {
                $parentId = $data['parent_id'] ?: null;
                if ((int) ($parentId ?: 0) !== (int) ($issue->parent_id ?: 0)) {
                    $this->assertParent($issue, $parentId ? (int) $parentId : null);
                    $issue->parent_id = $parentId;
                    $parent = $parentId ? Issue::query()->find($parentId) : null;
                    $sentences[] = [
                        $parent
                            ? $actor->name.' set the parent to '.$parent->identifier.'.'
                            : $actor->name.' cleared the parent issue.',
                        'parent',
                    ];
                }
            }

            if (array_key_exists('project_id', $data) && (int) $data['project_id'] !== (int) $issue->project_id) {
                $project = Project::query()->findOrFail($data['project_id']);
                if ($project->workspace_id !== $issue->workspace_id) {
                    throw ValidationException::withMessages(['project_id' => 'Project is in another workspace.']);
                }
                $previous = $issue->identifier;
                IssueIdentifier::query()->create([
                    'issue_id' => $issue->id,
                    'identifier' => $previous,
                ]);
                $number = $this->sequencer->next($project);
                $issue->project_id = $project->id;
                $issue->number = $number;
                $issue->identifier = Identifier::format($project->prefix, $number);
                $issue->unsetRelation('project');
                $sentences[] = [$actor->name.' moved '.$previous.' to '.$project->name.' as '.$issue->identifier.'.', 'project'];
            }

            if (array_key_exists('archived', $data)) {
                $should = (bool) $data['archived'];
                $isArchived = $issue->archived_at !== null;
                if ($should !== $isArchived) {
                    $issue->archived_at = $should ? now() : null;
                    $sentences[] = [
                        $should
                            ? $actor->name.' archived '.$issue->identifier.'.'
                            : $actor->name.' restored '.$issue->identifier.'.',
                        'archived',
                    ];
                }
            }

            if (array_key_exists('position', $data)) {
                $issue->position = $data['position'];
            }

            if (array_key_exists('label_ids', $data)) {
                $before = $issue->labels()->orderBy('name')->pluck('name')->all();
                $issue->labels()->sync($data['label_ids'] ?? []);
                $after = $issue->labels()->orderBy('name')->pluck('name')->all();
                if ($before !== $after) {
                    $from = $before ? implode(', ', $before) : 'none';
                    $to = $after ? implode(', ', $after) : 'none';
                    $sentences[] = [$actor->name.' changed labels from '.$from.' to '.$to.'.', 'labels'];
                }
            }

            if ($at) {
                $issue->updated_at = $at;
            }

            $issue->save();

            if (! $silent) {
                foreach ($sentences as [$body, $type]) {
                    $this->activity->onIssue($actor, $issue, $type, $body, at: $at);
                }
                if (collect($sentences)->contains(fn ($row) => $row[1] === 'assignee')) {
                    $this->notifyAssignment($actor, $issue);
                }
                if (collect($sentences)->contains(fn ($row) => $row[1] === 'status')) {
                    $this->notifyStatus($actor, $issue);
                }
                if ($sentences) {
                    $this->live->issue($actor, $issue, 'issue.updated');
                }
            }

            return $issue->refresh();
        });
    }

    public function delete(User $actor, Issue $issue): void
    {
        DB::transaction(function () use ($actor, $issue) {
            $this->activity->onIssue($actor, $issue, 'deleted', $actor->name.' deleted '.$issue->identifier.'.');
            $issue->delete();
            $this->live->issue($actor, $issue, 'issue.deleted');
        });
    }

    private function assertStatus(Project $project, int $statusId): IssueStatus
    {
        $status = IssueStatus::query()
            ->where('workspace_id', $project->workspace_id)
            ->find($statusId);

        if (! $status) {
            throw ValidationException::withMessages(['status_id' => 'Unknown status.']);
        }

        return $status;
    }

    private function assertParent(Issue $issue, ?int $parentId): void
    {
        if (! $parentId) {
            return;
        }

        if ($parentId === $issue->id) {
            throw ValidationException::withMessages(['parent_id' => 'An issue cannot be its own parent.']);
        }

        $cursor = Issue::query()->find($parentId);
        $guard = 0;
        while ($cursor && $guard++ < 30) {
            if ($cursor->id === $issue->id) {
                throw ValidationException::withMessages(['parent_id' => 'That parent would create a cycle.']);
            }
            $cursor = $cursor->parent;
        }
    }

    private function notifyAssignment(User $actor, Issue $issue): void
    {
        $issue->loadMissing('assignee');
        $assignee = $issue->assignee;
        if (! $assignee || $assignee->id === $actor->id) {
            return;
        }

        $assignee->notify(new TrackerNotification(
            'Assigned '.$issue->identifier,
            $actor->name.' assigned you '.$issue->identifier.' '.$issue->title,
            route('issues.show', $issue),
        ));
    }

    private function notifyStatus(User $actor, Issue $issue): void
    {
        $issue->loadMissing('status', 'assignee', 'reporter');
        $recipients = collect([$issue->assignee, $issue->reporter])
            ->filter()
            ->unique('id')
            ->reject(fn (User $user) => $user->id === $actor->id);

        foreach ($recipients as $user) {
            $user->notify(new TrackerNotification(
                $issue->identifier.' is '.$issue->status->name,
                $actor->name.' changed '.$issue->identifier.' to '.$issue->status->name.'.',
                route('issues.show', $issue),
            ));
        }
    }
}
