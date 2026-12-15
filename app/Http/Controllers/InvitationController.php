<?php

namespace App\Http\Controllers;

use App\Enums\WorkspaceRole;
use App\Models\Invitation;
use App\Models\User;
use App\Services\WorkspaceSetup;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class InvitationController extends Controller
{
    public function store(Request $request)
    {
        $workspace = $request->user()->workspace();
        $this->authorize('invite', $workspace);
        $data = $request->validate([
            'email' => ['required', 'email', 'max:160'],
            'role' => ['required', Rule::in(array_column(WorkspaceRole::cases(), 'value'))],
        ]);

        if (! $request->user()->isAdmin() && $data['role'] === WorkspaceRole::Admin->value) {
            abort(403);
        }

        $invitation = Invitation::query()->create([
            'workspace_id' => $workspace->id,
            'email' => $data['email'],
            'role' => $data['role'],
            'token' => Str::random(48),
            'invited_by' => $request->user()->id,
            'expires_at' => now()->addDays(14),
        ]);

        return back()->with('success', url('/invite/'.$invitation->token));
    }

    public function destroy(Request $request, Invitation $invitation)
    {
        $this->authorize('invite', $invitation->workspace);
        $invitation->delete();

        return back();
    }

    public function show(string $token)
    {
        $invitation = $this->openInvitation($token);

        return inertia('Auth/Invite', [
            'email' => $invitation->email,
            'workspace' => $invitation->workspace->name,
            'token' => $invitation->token,
        ]);
    }

    public function accept(Request $request, string $token, WorkspaceSetup $setup)
    {
        $invitation = $this->openInvitation($token);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'password' => ['required', 'string', 'min:8'],
        ]);

        $user = User::query()->where('email', $invitation->email)->first();
        if ($user && $user->password !== null) {
            return back()->withErrors(['email' => 'An account with this email already exists. Sign in instead.']);
        }

        if (! $user) {
            $username = strtolower((string) preg_replace('/[^a-z0-9]/', '', strstr($invitation->email, '@', true) ?: 'member'));
            $base = $username !== '' ? $username : 'member';
            $candidate = $base;
            $i = 2;
            while (User::query()->where('username', $candidate)->exists()) {
                $candidate = $base.$i;
                $i++;
            }
            $user = User::query()->create([
                'name' => $data['name'],
                'email' => $invitation->email,
                'username' => $candidate,
                'password' => $data['password'],
            ]);
        } else {
            $user->update(['name' => $data['name'], 'password' => $data['password']]);
        }

        $setup->addMember($invitation->workspace, $user, WorkspaceRole::from($invitation->role));
        $invitation->update(['accepted_at' => now()]);
        Auth::login($user);
        $request->session()->regenerate();

        return redirect()->route('inbox');
    }

    private function openInvitation(string $token): Invitation
    {
        $invitation = Invitation::query()->where('token', $token)->firstOrFail();
        abort_unless($invitation->isOpen(), 410);

        return $invitation;
    }
}
