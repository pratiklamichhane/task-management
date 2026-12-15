<?php

namespace App\Models;

use App\Enums\RelationType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class IssueRelation extends Model
{
    protected $fillable = ['issue_id', 'related_issue_id', 'type', 'created_by'];

    protected function casts(): array
    {
        return [
            'type' => RelationType::class,
        ];
    }

    public function issue(): BelongsTo
    {
        return $this->belongsTo(Issue::class);
    }

    public function related(): BelongsTo
    {
        return $this->belongsTo(Issue::class, 'related_issue_id');
    }
}
