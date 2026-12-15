<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProjectSequence extends Model
{
    protected $fillable = ['project_id', 'next_number'];

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }
}
