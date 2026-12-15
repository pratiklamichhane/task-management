<?php

namespace App\Console\Commands;

use App\Models\Workspace;
use App\Services\Trello\TrelloImporter;
use Illuminate\Console\Command;

class ImportTrello extends Command
{
    protected $signature = 'trello:import
        {paths* : Paths to Trello board JSON exports}
        {--prefix= : Project prefix. Used only when importing a single board}
        {--map=* : Map a Trello username to an email, as username:email}
        {--workspace= : Workspace id or slug. Defaults to the only workspace}';

    protected $description = 'Import one or more Trello board exports into the tracker';

    public function handle(TrelloImporter $importer): int
    {
        $workspace = $this->workspace();
        if (! $workspace) {
            $this->error('No workspace. Run php artisan tracker:install first.');

            return self::FAILURE;
        }

        $map = [];
        foreach ($this->option('map') as $pair) {
            if (! str_contains($pair, ':')) {
                $this->error('Invalid --map value "'.$pair.'". Use username:email.');

                return self::FAILURE;
            }
            [$username, $email] = explode(':', $pair, 2);
            $map[strtolower($username)] = $email;
        }

        $paths = $this->argument('paths');
        $prefix = count($paths) === 1 ? $this->option('prefix') : null;
        if (count($paths) > 1 && $this->option('prefix')) {
            $this->warn('--prefix is ignored when importing more than one board. Prefixes are derived from board names.');
        }

        foreach ($paths as $path) {
            $report = $importer->import($path, $workspace, $prefix, $map);
            $this->render($report);
        }

        return self::SUCCESS;
    }

    private function workspace(): ?Workspace
    {
        $key = $this->option('workspace');
        if ($key) {
            return Workspace::query()->where('id', $key)->orWhere('slug', $key)->first();
        }

        return Workspace::query()->orderBy('id')->first();
    }

    /**
     * @param  array<string, mixed>  $report
     */
    private function render(array $report): void
    {
        $this->newLine();
        $this->info($report['board_name'].' → '.($report['project'] ?? 'not imported'));
        $rows = [
            ['Boards', $report['boards']],
            ['Cards in file', $report['cards_in_file']],
            ['Cards imported', $report['cards_imported']],
            ['Cards already imported', $report['cards_already_imported']],
            ['Cards failed', $report['cards_failed']],
            ['Comments imported', $report['comments_imported']],
            ['Comments already imported', $report['comments_already_imported']],
            ['Labels imported', $report['labels_imported']],
            ['Checklists imported', $report['checklists_imported']],
            ['Attachments downloaded', $report['attachments_downloaded']],
            ['Attachments unavailable', $report['attachments_unavailable']],
            ['Attachments failed', $report['attachments_failed']],
            ['Members matched', $report['members_matched']],
            ['Members needing a mapping', count($report['members_unmapped'])],
            ['Skipped records', count($report['skipped'])],
            ['Failed records', count($report['failed'])],
        ];
        $this->table(['', 'Count'], $rows);

        foreach ($report['members_unmapped'] as $member) {
            $this->line('Unmapped: '.($member['name'] ?? $member['username']).' — '.$member['reason']);
        }
        foreach ($report['failed'] as $failed) {
            $this->error('Failed '.$failed['id'].': '.$failed['error']);
        }
        if ($report['limitations']) {
            $this->warn('Limitations');
            foreach (array_unique($report['limitations']) as $limitation) {
                $this->line('• '.$limitation);
            }
        }
        $this->line('Log: storage/app/private/'.$report['log']);
    }
}
