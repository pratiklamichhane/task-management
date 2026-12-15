<?php

namespace App\Models;

use App\Enums\StatusCategory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class IssueStatus extends Model
{
    protected $fillable = ['workspace_id', 'name', 'category', 'color', 'position', 'trello_list_id'];

    protected function casts(): array
    {
        return [
            'category' => StatusCategory::class,
        ];
    }

    public function workspace(): BelongsTo
    {
        return $this->belongsTo(Workspace::class);
    }

    public function issues(): HasMany
    {
        return $this->hasMany(Issue::class, 'status_id');
    }
}
