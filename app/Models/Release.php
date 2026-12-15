<?php

namespace App\Models;

use App\Enums\ReleaseStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Release extends Model
{
    protected $fillable = [
        'project_id', 'version', 'description', 'notes', 'status',
        'start_date', 'target_date', 'released_at', 'created_by', 'published_by',
    ];

    protected function casts(): array
    {
        return [
            'status' => ReleaseStatus::class,
            'start_date' => 'date',
            'target_date' => 'date',
            'released_at' => 'datetime',
        ];
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function publisher(): BelongsTo
    {
        return $this->belongsTo(User::class, 'published_by');
    }

    public function assignments(): HasMany
    {
        return $this->hasMany(ReleaseIssue::class);
    }
}
