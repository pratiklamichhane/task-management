<?php

namespace App\Http\Controllers;

use App\Models\Team;
use App\Support\Payload;
use Illuminate\Http\Request;

class TeamController extends Controller
{
    public function index(Request $request)
    {
        $workspace = $request->user()->workspace();

        return inertia('Teams/Index', [
            'teams' => $workspace->teams()->with('members')->orderBy('name')->get()->map(fn (Team $team) => [
                'id' => $team->id,
                'name' => $team->name,
                'description' => $team->description,
                'members' => $team->members->map(fn ($user) => Payload::user($user))->values(),
            ]),
            'people' => $workspace->members()->orderBy('name')->get()->map(fn ($user) => Payload::user($user))->values(),
            'can_manage' => $request->user()->isManager(),
        ]);
    }

    public function store(Request $request)
    {
        abort_unless($request->user()->isManager(), 403);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'description' => ['nullable', 'string'],
            'member_ids' => ['nullable', 'array'],
            'member_ids.*' => ['integer'],
        ]);
        $team = $request->user()->workspace()->teams()->create([
            'name' => $data['name'],
            'description' => $data['description'] ?? null,
        ]);
        $team->members()->sync($data['member_ids'] ?? []);

        return back();
    }

    public function update(Request $request, Team $team)
    {
        abort_unless($request->user()->isManager() && $request->user()->workspace()?->id === $team->workspace_id, 403);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'description' => ['nullable', 'string'],
            'member_ids' => ['nullable', 'array'],
            'member_ids.*' => ['integer'],
        ]);
        $team->update(['name' => $data['name'], 'description' => $data['description'] ?? null]);
        $team->members()->sync($data['member_ids'] ?? []);

        return back();
    }

    public function destroy(Request $request, Team $team)
    {
        abort_unless($request->user()->isManager() && $request->user()->workspace()?->id === $team->workspace_id, 403);
        $team->delete();

        return back();
    }
}
