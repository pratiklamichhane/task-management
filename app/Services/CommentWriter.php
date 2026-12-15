<?php

namespace App\Services;

use App\Models\Comment;
use App\Models\Issue;
use App\Models\User;
use App\Notifications\TrackerNotification;
use DateTimeInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class CommentWriter
{
    public function __construct(
        private ActivityLogger $activity,
        private LiveUpdates $live,
        private AttachmentStore $attachments,
    ) {}

    public function create(
        User $actor,
        Issue $issue,
        string $body,
        bool $silent = false,
        ?DateTimeInterface $at = null,
        ?string $trelloActionId = null,
    ): Comment {
        return DB::transaction(function () use ($actor, $issue, $body, $silent, $at, $trelloActionId) {
            $comment = new Comment([
                'issue_id' => $issue->id,
                'user_id' => $actor->id,
                'body' => $body,
                'trello_action_id' => $trelloActionId,
            ]);

            if ($at) {
                $comment->created_at = $at;
                $comment->updated_at = $at;
            }

            $comment->save();
            $this->attachments->claim($actor, $issue, $body, $comment);

            if (! $silent) {
                $this->activity->onIssue($actor, $issue, 'comment', $actor->name.' commented on '.$issue->identifier.'.', at: $at);
                $this->notify($actor, $issue, $body);
                $this->live->issue($actor, $issue, 'comment.created');
            }

            return $comment;
        });
    }

    public function update(User $actor, Comment $comment, string $body): Comment
    {
        $comment->update(['body' => $body]);
        $issue = $comment->issue;
        $this->attachments->claim($actor, $issue, $body, $comment);
        $this->activity->onIssue($actor, $issue, 'comment', $actor->name.' edited a comment on '.$issue->identifier.'.');
        $this->live->issue($actor, $issue, 'comment.updated');

        return $comment;
    }

    public function delete(User $actor, Comment $comment): void
    {
        $issue = $comment->issue;
        $comment->delete();
        $this->activity->onIssue($actor, $issue, 'comment', $actor->name.' deleted a comment on '.$issue->identifier.'.');
        $this->live->issue($actor, $issue, 'comment.deleted');
    }

    private function notify(User $actor, Issue $issue, string $body): void
    {
        $issue->loadMissing('assignee', 'workspace.members');
        $recipients = $this->mentioned($issue, $body);

        if ($issue->assignee && ! $recipients->contains('id', $issue->assignee_id)) {
            $recipients->push($issue->assignee);
        }

        foreach ($recipients->unique('id') as $user) {
            if ($user->id === $actor->id) {
                continue;
            }

            $isMention = $recipients->contains(fn (User $candidate) => $candidate->id === $user->id)
                && $this->bodyMentions($body, $user);
            $user->notify(new TrackerNotification(
                $isMention ? 'Mentioned on '.$issue->identifier : 'Comment on '.$issue->identifier,
                $actor->name.($isMention ? ' mentioned you on ' : ' commented on ').$issue->identifier,
                route('issues.show', $issue),
            ));
        }
    }

    private function mentioned(Issue $issue, string $body): Collection
    {
        preg_match_all('/@([A-Za-z0-9._-]+)/', $body, $matches);
        $names = array_unique($matches[1] ?? []);
        if (! $names) {
            return collect();
        }

        return User::query()
            ->whereIn('username', $names)
            ->whereHas('workspaces', fn ($query) => $query->where('workspaces.id', $issue->workspace_id))
            ->get();
    }

    private function bodyMentions(string $body, User $user): bool
    {
        if (! $user->username) {
            return false;
        }

        return (bool) preg_match('/@'.preg_quote($user->username, '/').'\b/i', $body);
    }
}
