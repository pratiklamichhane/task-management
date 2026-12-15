<?php

namespace App\Models;

use App\Enums\WorkspaceRole;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\Storage;

#[Fillable(['name', 'email', 'password', 'username', 'avatar_path', 'trello_member_id', 'trello_username'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    private ?string $roleCache = null;

    private bool $roleResolved = false;

    private ?Workspace $workspaceCache = null;

    private bool $workspaceResolved = false;

    /** @var list<int>|null */
    private ?array $projectIdCache = null;

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
        ];
    }

    public function workspaces(): BelongsToMany
    {
        return $this->belongsToMany(Workspace::class, 'workspace_members')
            ->withPivot('role')
            ->withTimestamps();
    }

    public function projects(): BelongsToMany
    {
        return $this->belongsToMany(Project::class, 'project_user')->withTimestamps();
    }

    public function teams(): BelongsToMany
    {
        return $this->belongsToMany(Team::class, 'team_user')->withTimestamps();
    }

    public function assignedIssues(): HasMany
    {
        return $this->hasMany(Issue::class, 'assignee_id');
    }

    public function savedViews(): HasMany
    {
        return $this->hasMany(SavedView::class);
    }

    public function activities(): HasMany
    {
        return $this->hasMany(Activity::class);
    }

    public function workspace(): ?Workspace
    {
        if (! $this->workspaceResolved) {
            $this->workspaceCache = $this->workspaces()->first();
            $this->workspaceResolved = true;
        }

        return $this->workspaceCache;
    }

    public function role(): ?string
    {
        if (! $this->roleResolved) {
            $this->roleCache = $this->workspace()?->pivot->role;
            $this->roleResolved = true;
        }

        return $this->roleCache;
    }

    public function isAdmin(): bool
    {
        return $this->role() === WorkspaceRole::Admin->value;
    }

    public function isManager(): bool
    {
        return in_array($this->role(), [WorkspaceRole::Admin->value, WorkspaceRole::Manager->value], true);
    }

    /**
     * @return list<int>
     */
    public function projectIds(): array
    {
        if ($this->projectIdCache !== null) {
            return $this->projectIdCache;
        }

        $workspace = $this->workspace();
        if (! $workspace) {
            return $this->projectIdCache = [];
        }

        if ($this->isManager()) {
            return $this->projectIdCache = Project::query()
                ->where('workspace_id', $workspace->id)
                ->pluck('id')
                ->all();
        }

        return $this->projectIdCache = $this->projects()
            ->where('projects.workspace_id', $workspace->id)
            ->pluck('projects.id')
            ->all();
    }

    public function initials(): string
    {
        $parts = preg_split('/\s+/', trim($this->name)) ?: [];
        $letters = '';
        foreach (array_slice($parts, 0, 2) as $part) {
            $letters .= mb_strtoupper(mb_substr($part, 0, 1));
        }

        return $letters !== '' ? $letters : '?';
    }

    public function avatarUrl(): ?string
    {
        if (! $this->avatar_path || ! Storage::disk(config('tracker.attachments.disk'))->exists($this->avatar_path)) {
            return null;
        }

        return route('avatars.show', $this);
    }
}
