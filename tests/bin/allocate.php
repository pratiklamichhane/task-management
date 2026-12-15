<?php

use App\Models\IssueStatus;
use App\Models\Project;
use App\Models\User;
use App\Services\IssueWriter;
use Illuminate\Contracts\Console\Kernel;

require __DIR__.'/../../vendor/autoload.php';

$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$project = Project::query()->first();
$user = User::query()->first();
if (! $project || ! $user) {
    fwrite(STDERR, "missing project or user\n");
    exit(1);
}

$status = IssueStatus::query()
    ->where('workspace_id', $project->workspace_id)
    ->where('name', 'Todo')
    ->first();

if (! $status) {
    fwrite(STDERR, "missing status\n");
    exit(1);
}

$issue = app(IssueWriter::class)->create($user, [
    'project_id' => $project->id,
    'title' => 'Race '.getmypid(),
    'status_id' => $status->id,
]);

echo $issue->number, "\n";
