<?php

namespace App\Models;

use App\Enums\Priority;
use App\Enums\StatusCategory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

class Issue extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'workspace_id', 'project_id', 'number', 'identifier', 'title', 'description',
        'status_id', 'priority', 'category_id', 'assignee_id', 'reporter_id', 'parent_id',
        'due_date', 'position', 'archived_at', 'trello_card_id', 'trello_board_id',
        'trello_url', 'trello_short_url',
    ];

    protected function casts(): array
    {
        return [
            'priority' => Priority::class,
            'due_date' => 'date',
            'archived_at' => 'datetime',
            'position' => 'float',
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'identifier';
    }

    public function workspace(): BelongsTo
    {
        return $this->belongsTo(Workspace::class);
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function status(): BelongsTo
    {
        return $this->belongsTo(IssueStatus::class, 'status_id');
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(IssueCategory::class, 'category_id');
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assignee_id');
    }

    public function reporter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reporter_id');
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(Issue::class, 'parent_id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(Issue::class, 'parent_id');
    }

    public function labels(): BelongsToMany
    {
        return $this->belongsToMany(Label::class, 'issue_label');
    }

    public function comments(): HasMany
    {
        return $this->hasMany(Comment::class)->orderBy('created_at');
    }

    public function attachments(): HasMany
    {
        return $this->hasMany(Attachment::class);
    }

    public function activities(): HasMany
    {
        return $this->hasMany(Activity::class)->orderBy('created_at');
    }

    public function relations(): HasMany
    {
        return $this->hasMany(IssueRelation::class, 'issue_id');
    }

    public function incomingRelations(): HasMany
    {
        return $this->hasMany(IssueRelation::class, 'related_issue_id');
    }

    public function checklists(): HasMany
    {
        return $this->hasMany(Checklist::class)->orderBy('position');
    }

    public function releaseIssue(): HasOne
    {
        return $this->hasOne(ReleaseIssue::class);
    }

    public function scopeVisibleTo($query, User $user)
    {
        $ids = $user->projectIds();

        return $query->where('workspace_id', $user->workspace()?->id)
            ->where(function ($inner) use ($user, $ids) {
                $inner->whereIn('project_id', $ids)
                    ->orWhere('assignee_id', $user->id)
                    ->orWhere('reporter_id', $user->id);
            });
    }

    public function scopeNotDone($query)
    {
        return $query->whereHas('status', function ($status) {
            $status->whereNotIn('category', [
                StatusCategory::Completed->value,
                StatusCategory::Cancelled->value,
            ]);
        });
    }
}
