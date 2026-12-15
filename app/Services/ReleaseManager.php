<?php

namespace App\Services;

use App\Enums\ReleaseStatus;
use App\Enums\StatusCategory;
use App\Models\Issue;
use App\Models\Release;
use App\Models\ReleaseIssue;
use App\Models\User;
use App\Notifications\TrackerNotification;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ReleaseManager
{
    public function __construct(
        private ActivityLogger $activity,
        private LiveUpdates $live,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(User $actor, array $data): Release
    {
        $release = Release::query()->create([
            'project_id' => $data['project_id'],
            'version' => $data['version'],
            'description' => $data['description'] ?? null,
            'notes' => $data['notes'] ?? null,
            'status' => $data['status'] ?? ReleaseStatus::Planned->value,
            'start_date' => $data['start_date'] ?? null,
            'target_date' => $data['target_date'] ?? null,
            'created_by' => $actor->id,
        ]);

        $release->load('project');
        $this->activity->onRelease($actor, $release, 'release', $actor->name.' created release '.$release->version.'.');
        $this->live->release($actor, $release, 'release.updated');

        return $release;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(User $actor, Release $release, array $data): Release
    {
        $release->fill(collect($data)->only([
            'version', 'description', 'notes', 'status', 'start_date', 'target_date',
        ])->all());
        $release->save();
        $release->load('project');
        $this->activity->onRelease($actor, $release, 'release', $actor->name.' updated release '.$release->version.'.');
        $this->live->release($actor, $release, 'release.updated');

        return $release;
    }

    public function assign(User $actor, Issue $issue, ?Release $release): void
    {
        DB::transaction(function () use ($actor, $issue, $release) {
            $current = $issue->releaseIssue()->with('release')->first();

            if ($release && $release->project_id !== $issue->project_id) {
                throw ValidationException::withMessages([
                    'release_id' => 'That release belongs to another project.',
                ]);
            }

            if (! $release) {
                if ($current) {
                    $name = $current->release->version;
                    $current->delete();
                    $this->activity->onIssue($actor, $issue, 'release', $actor->name.' removed '.$issue->identifier.' from '.$name.'.');
                    $this->live->issue($actor, $issue, 'issue.updated');
                }

                return;
            }

            $from = $current?->release;
            if ($from && $from->id === $release->id) {
                return;
            }

            if ($current) {
                $current->update([
                    'release_id' => $release->id,
                    'assigned_by' => $actor->id,
                ]);
                $body = $actor->name.' moved '.$issue->identifier.' from '.$from->version.' to '.$release->version.'.';
            } else {
                ReleaseIssue::query()->create([
                    'release_id' => $release->id,
                    'issue_id' => $issue->id,
                    'assigned_by' => $actor->id,
                ]);
                $body = $actor->name.' added '.$issue->identifier.' to '.$release->version.'.';
            }

            $this->activity->onIssue($actor, $issue, 'release', $body, ['release_id' => $release->id]);
            $issue->loadMissing('assignee');
            if ($issue->assignee && $issue->assignee_id !== $actor->id) {
                $issue->assignee->notify(new TrackerNotification(
                    $issue->identifier.' → '.$release->version,
                    $body,
                    route('releases.show', $release),
                ));
            }
            $this->live->issue($actor, $issue, 'issue.updated');
            $this->live->release($actor, $release, 'release.updated');
        });
    }

    public function notesFromCompleted(Release $release): string
    {
        $issues = Issue::query()
            ->whereHas('releaseIssue', fn ($query) => $query->where('release_id', $release->id))
            ->whereHas('status', fn ($query) => $query->where('category', StatusCategory::Completed->value))
            ->with('category')
            ->orderBy('number')
            ->get();

        if ($issues->isEmpty()) {
            return '';
        }

        $grouped = $issues->groupBy(fn (Issue $issue) => $issue->category?->name ?? 'Other');
        $lines = [];
        foreach ($grouped as $name => $group) {
            $lines[] = '## '.$name;
            foreach ($group as $issue) {
                $lines[] = '- '.$issue->identifier.' '.$issue->title;
            }
            $lines[] = '';
        }

        return trim(implode("\n", $lines))."\n";
    }

    public function publish(User $actor, Release $release): Release
    {
        return DB::transaction(function () use ($actor, $release) {
            if (! $release->notes) {
                $release->notes = $this->notesFromCompleted($release);
            }

            $release->status = ReleaseStatus::Released;
            $release->released_at = now();
            $release->published_by = $actor->id;
            $release->save();
            $release->load('project.members');

            $this->activity->onRelease(
                $actor,
                $release,
                'release',
                $actor->name.' published '.$release->version.'.',
            );

            foreach ($release->project->members as $member) {
                if ($member->id === $actor->id) {
                    continue;
                }
                $member->notify(new TrackerNotification(
                    $release->version.' published',
                    $actor->name.' published '.$release->project->name.' '.$release->version.'.',
                    route('releases.show', $release),
                ));
            }

            $this->live->release($actor, $release, 'release.updated');

            return $release;
        });
    }
}
