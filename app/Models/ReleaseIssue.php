<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ReleaseIssue extends Model
{
    protected $table = 'release_issue';

    protected $fillable = ['release_id', 'issue_id', 'assigned_by'];

    public function release(): BelongsTo
    {
        return $this->belongsTo(Release::class);
    }

    public function issue(): BelongsTo
    {
        return $this->belongsTo(Issue::class);
    }
}
