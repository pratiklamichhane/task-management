<?php

namespace App\Http\Middleware;

use App\Enums\Priority;
use App\Models\IssueStatus;
use App\Models\Project;
use App\Models\SavedView;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    protected $rootView = 'app';

    public function share(Request $request): array
    {
        $user = $request->user();

        return array_merge(parent::share($request), [
            'auth' => [
                'user' => $user ? [
                    'id' => $user->id,
                    'name' => $user->name,
                    'email' => $user->email,
                    'username' => $user->username,
                    'role' => $user->role(),
                    'initials' => $user->initials(),
                    'avatar' => $user->avatarUrl(),
                    'is_admin' => $user->isAdmin(),
                    'is_manager' => $user->isManager(),
                ] : null,
            ],
            'workspace' => fn () => $user?->workspace() ? [
                'id' => $user->workspace()->id,
                'name' => $user->workspace()->name,
            ] : null,
            'navProjects' => fn () => $user
                ? Project::query()->whereIn('id', $user->projectIds())->orderBy('name')->get(['id', 'name', 'prefix', 'color', 'icon'])
                : [],
            'statuses' => fn () => $user?->workspace()
                ? IssueStatus::query()->where('workspace_id', $user->workspace()->id)->orderBy('position')->get(['id', 'name', 'color', 'category'])
                : [],
            'priorities' => collect(Priority::cases())->map(fn (Priority $priority) => [
                'value' => $priority->value,
                'label' => $priority->label(),
            ])->values(),
            'people' => fn () => $user?->workspace()
                ? $user->workspace()->members()->orderBy('users.name')->get(['users.id', 'users.name', 'users.username'])
                : [],
            'labels' => fn () => $user?->workspace()
                ? $user->workspace()->labels()->orderBy('name')->get(['id', 'name', 'color'])
                : [],
            'savedViews' => fn () => $user
                ? SavedView::query()->where('user_id', $user->id)->latest()->limit(12)->get(['id', 'name', 'layout', 'filters'])
                : [],
            'unread' => fn () => $user ? $user->unreadNotifications()->count() : 0,
            'notifications' => fn () => $user
                ? $user->notifications()->latest()->limit(8)->get()->map(fn ($notification) => [
                    'id' => $notification->id,
                    'title' => $notification->data['title'] ?? '',
                    'body' => $notification->data['body'] ?? '',
                    'url' => $notification->data['url'] ?? '/',
                    'read' => $notification->read_at !== null,
                    'created_human' => $notification->created_at?->diffForHumans(),
                ])
                : [],
            'reverb' => fn () => config('broadcasting.default') === 'reverb' ? [
                'key' => config('broadcasting.connections.reverb.key'),
                'host' => config('reverb.apps.apps.0.options.host') ?: 'localhost',
                'port' => (int) (config('reverb.apps.apps.0.options.port') ?: 8080),
                'scheme' => config('reverb.apps.apps.0.options.scheme') ?: 'http',
            ] : null,
            'flash' => [
                'success' => fn () => $request->session()->get('success'),
            ],
        ]);
    }
}
