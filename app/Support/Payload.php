<?php

namespace App\Support;

use App\Models\Attachment;
use App\Models\Comment;
use App\Models\Issue;
use App\Models\Project;
use App\Models\Release;
use App\Models\User;
use App\Services\Markdown;

class Payload
{
    public static function user(?User $user, bool $withEmail = false): ?array
    {
        if (! $user) {
            return null;
        }

        return array_filter([
            'id' => $user->id,
            'name' => $user->name,
            'username' => $user->username,
            'initials' => $user->initials(),
            'avatar' => $user->avatarUrl(),
            'email' => $withEmail ? $user->email : null,
        ], fn ($value) => $value !== null);
    }

    public static function issue(Issue $issue): array
    {
        return [
            'id' => $issue->id,
            'identifier' => $issue->identifier,
            'title' => $issue->title,
            'priority' => $issue->priority->value,
            'due_date' => $issue->due_date?->toDateString(),
            'updated_at' => $issue->updated_at?->toIso8601String(),
            'updated_human' => $issue->updated_at?->diffForHumans(),
            'created_label' => $issue->created_at?->format('M j'),
            'comment_count' => $issue->comments_count ?? null,
            'status' => $issue->status ? [
                'id' => $issue->status->id,
                'name' => $issue->status->name,
                'color' => $issue->status->color,
                'category' => $issue->status->category->value,
            ] : null,
            'project' => $issue->project ? [
                'id' => $issue->project->id,
                'prefix' => $issue->project->prefix,
                'name' => $issue->project->name,
                'color' => $issue->project->color,
                'icon' => $issue->project->icon,
            ] : null,
            'category' => $issue->category ? [
                'id' => $issue->category->id,
                'name' => $issue->category->name,
                'color' => $issue->category->color,
            ] : null,
            'assignee' => self::user($issue->assignee),
            'labels' => $issue->labels->map(fn ($label) => [
                'id' => $label->id,
                'name' => $label->name,
                'color' => $label->color,
            ])->values()->all(),
        ];
    }

    public static function issueDetail(Issue $issue, User $viewer): array
    {
        $markdown = app(Markdown::class);
        $usernames = $issue->workspace->members->pluck('username')->filter()->values()->all();
        $row = self::issue($issue);
        $row['description'] = $issue->description;
        $row['description_html'] = $markdown->toHtml($issue->description, $issue->attachments, $usernames);
        $row['archived_at'] = $issue->archived_at?->toIso8601String();
        $row['trello_url'] = $issue->trello_url;
        $row['reporter'] = self::user($issue->reporter);
        $row['parent'] = $issue->parent ? [
            'identifier' => $issue->parent->identifier,
            'title' => $issue->parent->title,
        ] : null;
        $row['children'] = $issue->children->map(fn (Issue $child) => [
            'identifier' => $child->identifier,
            'title' => $child->title,
            'status' => $child->status?->name,
        ])->values()->all();
        $row['relations'] = self::relations($issue);
        $row['release'] = $issue->releaseIssue?->release ? [
            'id' => $issue->releaseIssue->release->id,
            'version' => $issue->releaseIssue->release->version,
        ] : null;
        $row['checklists'] = $issue->checklists->map(fn ($list) => [
            'id' => $list->id,
            'title' => $list->title,
            'items' => $list->items->map(fn ($item) => [
                'id' => $item->id,
                'content' => $item->content,
                'completed' => $item->completed,
            ])->values()->all(),
        ])->values()->all();
        $row['attachments'] = $issue->attachments->map(fn (Attachment $file) => self::attachment($file))->values()->all();
        $row['comments'] = $issue->comments->map(function (Comment $comment) use ($markdown, $issue, $usernames, $viewer) {
            return [
                'id' => $comment->id,
                'body' => $comment->body,
                'html' => $markdown->toHtml($comment->body, $issue->attachments, $usernames),
                'created_at' => $comment->created_at?->toIso8601String(),
                'created_human' => $comment->created_at?->diffForHumans(),
                'user' => self::user($comment->user),
                'can_edit' => $viewer->can('update', $comment),
            ];
        })->values()->all();
        $row['activity'] = $issue->activities->map(fn ($entry) => [
            'id' => $entry->id,
            'type' => $entry->type,
            'body' => $entry->body,
            'created_at' => $entry->created_at?->toIso8601String(),
            'created_human' => $entry->created_at?->diffForHumans(),
            'user' => self::user($entry->user),
        ])->values()->all();
        $row['can'] = [
            'update' => $viewer->can('update', $issue),
            'delete' => $viewer->can('delete', $issue),
        ];

        return $row;
    }

    public static function attachment(Attachment $file): array
    {
        return [
            'id' => $file->id,
            'name' => $file->original_name,
            'mime' => $file->mime,
            'size' => $file->size,
            'status' => $file->download_status,
            'error' => $file->download_error,
            'is_image' => $file->isImage() && $file->download_status === 'stored',
            'url' => $file->download_status === 'stored' ? route('attachments.show', $file) : null,
            'source_url' => $file->source_url,
        ];
    }

    public static function project(Project $project): array
    {
        return [
            'id' => $project->id,
            'name' => $project->name,
            'prefix' => $project->prefix,
            'description' => $project->description,
            'icon' => $project->icon,
            'color' => $project->color,
            'status' => $project->status->value,
            'start_date' => $project->start_date?->toDateString(),
            'target_date' => $project->target_date?->toDateString(),
            'lead' => $project->relationLoaded('lead') ? self::user($project->lead) : null,
            'members' => $project->relationLoaded('members')
                ? $project->members->map(fn (User $user) => self::user($user))->values()->all()
                : [],
            'issue_count' => $project->issues_count ?? null,
            'trello_url' => $project->trello_url,
        ];
    }

    public static function release(Release $release): array
    {
        return [
            'id' => $release->id,
            'version' => $release->version,
            'description' => $release->description,
            'notes' => $release->notes,
            'status' => $release->status->value,
            'status_label' => $release->status->label(),
            'start_date' => $release->start_date?->toDateString(),
            'target_date' => $release->target_date?->toDateString(),
            'released_at' => $release->released_at?->toIso8601String(),
            'project' => $release->relationLoaded('project') && $release->project ? [
                'id' => $release->project->id,
                'prefix' => $release->project->prefix,
                'name' => $release->project->name,
                'color' => $release->project->color,
            ] : null,
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private static function relations(Issue $issue): array
    {
        $rows = [];
        foreach ($issue->relations as $relation) {
            if (! $relation->related) {
                continue;
            }
            $rows[] = [
                'id' => $relation->id,
                'type' => $relation->type->value,
                'direction' => 'out',
                'identifier' => $relation->related->identifier,
                'title' => $relation->related->title,
            ];
        }
        foreach ($issue->incomingRelations as $relation) {
            if (! $relation->issue) {
                continue;
            }
            $rows[] = [
                'id' => $relation->id,
                'type' => $relation->type->value,
                'direction' => 'in',
                'identifier' => $relation->issue->identifier,
                'title' => $relation->issue->title,
            ];
        }

        return $rows;
    }
}
