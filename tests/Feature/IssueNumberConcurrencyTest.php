<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Process;
use Tests\TestCase;

class IssueNumberConcurrencyTest extends TestCase
{
    use RefreshDatabase;

    public function test_two_processes_receive_different_numbers(): void
    {
        $database = storage_path('framework/concurrency-'.uniqid().'.sqlite');
        touch($database);

        $env = [
            'APP_ENV' => 'testing',
            'DB_CONNECTION' => 'sqlite',
            'DB_DATABASE' => $database,
            'BROADCAST_CONNECTION' => 'null',
            'CACHE_STORE' => 'array',
            'SESSION_DRIVER' => 'array',
            'QUEUE_CONNECTION' => 'sync',
        ];

        try {
            $migrate = Process::path(base_path())->timeout(60)->env($env)->run(['php', 'artisan', 'migrate', '--force']);
            $this->assertTrue($migrate->successful(), $migrate->errorOutput());

            $this->seedFile($database);

            $pending = fn () => Process::path(base_path())->timeout(30)->env($env);
            $first = $pending()->start(['php', 'tests/bin/allocate.php']);
            $second = $pending()->start(['php', 'tests/bin/allocate.php']);
            $firstResult = $first->wait();
            $secondResult = $second->wait();

            $this->assertTrue($firstResult->successful(), $firstResult->errorOutput().$firstResult->output());
            $this->assertTrue($secondResult->successful(), $secondResult->errorOutput().$secondResult->output());

            $pdo = new \PDO('sqlite:'.$database);
            $numbers = $pdo->query('select number from issues order by number')->fetchAll(\PDO::FETCH_COLUMN);
            $this->assertSame(
                ['1', '2'],
                array_map('strval', $numbers),
                $firstResult->errorOutput().$secondResult->errorOutput(),
            );
        } finally {
            @unlink($database);
            @unlink($database.'-wal');
            @unlink($database.'-shm');
        }
    }

    private function seedFile(string $database): void
    {
        $script = <<<'PHP'
<?php
require "vendor/autoload.php";
$app = require "bootstrap/app.php";
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$setup = $app->make(App\Services\WorkspaceSetup::class);
$workspace = $setup->workspace("Workspace");
$user = App\Models\User::query()->create([
    "name" => "Admin",
    "email" => "admin@localhost",
    "username" => "admin",
    "password" => "password",
]);
$setup->addMember($workspace, $user, App\Enums\WorkspaceRole::Admin);
$setup->createProject($workspace, ["name" => "Bug Tracking", "prefix" => "BT"], $user);
echo "ok\n";
PHP;
        $path = storage_path('framework/seed-concurrency.php');
        file_put_contents($path, $script);
        $result = Process::path(base_path())->timeout(30)->env([
            'APP_ENV' => 'testing',
            'DB_CONNECTION' => 'sqlite',
            'DB_DATABASE' => $database,
            'BROADCAST_CONNECTION' => 'null',
            'CACHE_STORE' => 'array',
            'SESSION_DRIVER' => 'array',
            'QUEUE_CONNECTION' => 'sync',
        ])->run(['php', $path]);
        @unlink($path);
        $this->assertTrue($result->successful(), $result->errorOutput().$result->output());
    }
}
