<?php

namespace App\Console\Commands;

use App\Enums\WorkspaceRole;
use App\Models\User;
use App\Models\Workspace;
use App\Services\WorkspaceSetup;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

class InstallTracker extends Command
{
    protected $signature = 'tracker:install
        {--name= : Workspace name}
        {--email= : Administrator email}
        {--admin= : Administrator name}
        {--password= : Administrator password. Generated when omitted}';

    protected $description = 'Create the workspace and the first administrator';

    public function handle(WorkspaceSetup $setup): int
    {
        if (Workspace::query()->exists()) {
            $this->info('A workspace already exists.');

            return self::SUCCESS;
        }

        $workspaceName = $this->option('name') ?: config('tracker.workspace');
        $email = $this->option('email') ?: env('ADMIN_EMAIL');
        $adminName = $this->option('admin') ?: env('ADMIN_NAME', 'Administrator');
        $password = $this->option('password') ?: env('ADMIN_PASSWORD');
        $generated = false;

        if (! $email) {
            $this->error('Set --email or ADMIN_EMAIL.');

            return self::FAILURE;
        }

        if (! $password) {
            $password = Str::password(20, symbols: false);
            $generated = true;
        }

        $username = strtolower((string) preg_replace('/[^a-z0-9]/', '', strtolower($adminName)));
        if (strlen($username) < 2) {
            $username = 'admin';
        }

        $workspace = $setup->workspace($workspaceName);
        $user = User::query()->create([
            'name' => $adminName,
            'email' => $email,
            'username' => $username,
            'password' => $password,
        ]);
        $setup->addMember($workspace, $user, WorkspaceRole::Admin);

        $this->info('Workspace "'.$workspace->name.'" is ready.');
        $this->line('Sign in as '.$email);
        if ($generated) {
            $this->warn('Password: '.$password);
            $this->line('Change it after the first sign-in. It is not stored in the repository.');
        }

        return self::SUCCESS;
    }
}
