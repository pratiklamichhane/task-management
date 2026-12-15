<?php

namespace App\Http\Controllers;

use App\Enums\WorkspaceRole;
use App\Models\Issue;
use App\Models\User;
use App\Support\Payload;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class MemberController extends Controller
{
    public function index(Request $request)
    {
        $workspace = $request->user()->workspace();
        $members = $workspace->members()->orderBy('name')->get()->map(fn (User $user) => [
            ...Payload::user($user, true),
            'role' => $user->pivot->role,
            'needs_password' => $user->password === null,
        ]);

        return inertia('Members/Index', [
            'members' => $members,
            'can_invite' => $request->user()->can('invite', $workspace),
            'can_manage' => $request->user()->isAdmin(),
            'invitations' => $request->user()->can('invite', $workspace)
                ? $workspace->invitations()->whereNull('accepted_at')->latest()->get(['id', 'email', 'role', 'token', 'expires_at'])
                : [],
        ]);
    }

    public function show(Request $request, User $member)
    {
        abort_unless($request->user()->workspace()?->id === $member->workspace()?->id, 404);
        $issues = Issue::query()
            ->visibleTo($request->user())
            ->where('assignee_id', $member->id)
            ->with(['status', 'project', 'category', 'assignee', 'labels'])
            ->latest('updated_at')
            ->limit(30)
            ->get()
            ->map(fn (Issue $issue) => Payload::issue($issue));

        $activity = $member->activities()->latest()->limit(20)->get(['id', 'body', 'created_at']);

        return inertia('Members/Show', [
            'member' => [
                ...Payload::user($member, true),
                'role' => $member->role(),
            ],
            'issues' => $issues,
            'activity' => $activity->map(fn ($entry) => [
                'id' => $entry->id,
                'body' => $entry->body,
                'created_human' => $entry->created_at?->diffForHumans(),
            ]),
        ]);
    }

    public function update(Request $request, User $member)
    {
        $actor = $request->user();
        $workspace = $actor->workspace();
        abort_unless($workspace && $member->workspace()?->id === $workspace->id, 403);

        $data = $request->validate([
            'name' => ['sometimes', 'string', 'max:120'],
            'email' => ['sometimes', 'email', 'max:160', Rule::unique('users', 'email')->ignore($member->id)],
            'role' => ['sometimes', Rule::in(array_column(WorkspaceRole::cases(), 'value'))],
            'password' => ['nullable', 'string', 'min:8'],
            'avatar' => ['nullable', 'image', 'max:2048'],
        ]);

        $managingOther = $actor->id !== $member->id;
        if ($managingOther && ! $actor->isAdmin()) {
            abort(403);
        }
        if (! $managingOther) {
            unset($data['role'], $data['email']);
        }
        if (isset($data['role'])) {
            $this->guardLastAdmin($workspace, $member, $data['role']);
            $workspace->members()->updateExistingPivot($member->id, ['role' => $data['role']]);
        }
        if (! empty($data['password'])) {
            $member->password = $data['password'];
        }
        if (isset($data['name'])) {
            $member->name = $data['name'];
        }
        if (isset($data['email'])) {
            $member->email = $data['email'];
        }
        if ($request->file('avatar')) {
            if ($member->avatar_path) {
                Storage::disk(config('tracker.attachments.disk'))->delete($member->avatar_path);
            }
            $member->avatar_path = $request->file('avatar')->store('avatars', config('tracker.attachments.disk'));
        }
        $member->save();

        return back();
    }

    private function guardLastAdmin($workspace, User $member, string $role): void
    {
        if ($role === WorkspaceRole::Admin->value || $member->role() !== WorkspaceRole::Admin->value) {
            return;
        }

        $admins = $workspace->members()->wherePivot('role', WorkspaceRole::Admin->value)->count();
        if ($admins < 2) {
            throw ValidationException::withMessages(['role' => 'The workspace needs at least one administrator.']);
        }
    }
}
