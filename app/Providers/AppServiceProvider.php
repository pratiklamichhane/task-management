<?php

namespace App\Providers;

use App\Models\Issue;
use App\Models\IssueIdentifier;
use App\Models\Project;
use App\Support\Identifier;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Events\ConnectionEstablished;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        Model::preventLazyLoading(! $this->app->isProduction());

        Event::listen(ConnectionEstablished::class, function (ConnectionEstablished $event) {
            if ($event->connection->getDriverName() !== 'sqlite') {
                return;
            }

            $pdo = $event->connection->getPdo();
            $pdo->exec('PRAGMA busy_timeout = 5000');

            $database = (string) $event->connection->getDatabaseName();
            if ($database !== '' && $database !== ':memory:') {
                $pdo->exec('PRAGMA journal_mode = WAL');
            }
        });

        RateLimiter::for('login', fn (Request $request) => Limit::perMinute(5)->by($request->ip()));
        RateLimiter::for('search', fn (Request $request) => Limit::perMinute(90)->by($request->user()?->id ?: $request->ip()));
        RateLimiter::for('uploads', fn (Request $request) => Limit::perMinute(30)->by($request->user()?->id ?: $request->ip()));

        Route::bind('issue', function (string $value) {
            $parsed = Identifier::parse($value);
            abort_unless($parsed, 404);

            $issue = Issue::query()->where('identifier', $parsed['identifier'])->first()
                ?? IssueIdentifier::query()->where('identifier', $parsed['identifier'])->first()?->issue;

            abort_unless($issue, 404);

            return $issue;
        });

        Route::bind('project', function (string $value) {
            return Project::query()->where('prefix', strtoupper($value))->firstOrFail();
        });
    }
}
