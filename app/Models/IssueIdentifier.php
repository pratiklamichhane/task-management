<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class IssueIdentifier extends Model
{
    protected $fillable = ['issue_id', 'identifier'];

    public function issue(): BelongsTo
    {
        return $this->belongsTo(Issue::class);
    }
}
