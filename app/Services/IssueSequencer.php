<?php

namespace App\Services;

use App\Models\Project;
use App\Models\ProjectSequence;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class IssueSequencer
{
    /**
     * Next identifier number for a project. The counter only moves forward,
     * including after deletes, so numbers are never reused.
     * Row lock instead of MAX(number) + 1.
     */
    public function next(Project $project): int
    {
        return DB::transaction(function () use ($project) {
            $sequence = ProjectSequence::query()
                ->where('project_id', $project->id)
                ->lockForUpdate()
                ->first();

            if (! $sequence) {
                throw new RuntimeException('Project sequence is missing for '.$project->prefix.'.');
            }

            $number = $sequence->next_number;
            $sequence->next_number = $number + 1;
            $sequence->save();

            return $number;
        });
    }
}
