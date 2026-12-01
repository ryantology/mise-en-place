<?php

namespace App\Http\Controllers;

use App\Exceptions\InviteEmailFailedException;
use App\Models\User;
use App\Services\InviteService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class UserController extends Controller
{
    public function index(): Response
    {
        $users = User::query()
            ->withCount('passkeys')
            ->withExists(['invites as has_pending_invite' => fn ($query) => $query
                ->whereNull('used_at')
                ->whereNull('revoked_at')
                ->where('expires_at', '>', now()),
            ])
            ->orderBy('id')
            ->get()
            ->map(fn (User $user) => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'is_admin' => $user->is_admin,
                'passkey_count' => $user->passkeys_count,
                'has_pending_invite' => (bool) $user->has_pending_invite,
            ]);

        return Inertia::render('Users/Index', [
            'users' => $users,
        ]);
    }

    public function store(Request $request, InviteService $inviteService): RedirectResponse
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')],
        ]);

        try {
            $inviteService->inviteNewUser($validated['email'], $validated['name']);
        } catch (InviteEmailFailedException $exception) {
            return $this->inviteEmailFailed($exception);
        }

        return redirect()->route('users.index')
            ->with('success', "Invite sent to {$validated['email']}.");
    }

    public function invite(Request $request, User $user, InviteService $inviteService): RedirectResponse
    {
        $validated = $request->validate([
            'revoke_existing' => 'nullable|boolean',
        ]);

        try {
            $inviteService->issue($user, (bool) ($validated['revoke_existing'] ?? false));
        } catch (InviteEmailFailedException $exception) {
            return $this->inviteEmailFailed($exception);
        }

        return redirect()->route('users.index')
            ->with('success', "Invite sent to {$user->email}.");
    }

    /**
     * The invite was saved but not emailed. Log the cause without the invite URL.
     */
    private function inviteEmailFailed(InviteEmailFailedException $exception): RedirectResponse
    {
        $cause = $exception->getPrevious() ?? $exception;

        Log::error('Invite email could not be sent', [
            'exception' => $cause::class,
            'message' => $cause->getMessage(),
        ]);

        return redirect()->route('users.index')
            ->with('error', 'Saved, but the invite email could not be sent. Check the mail settings, then use Send invite to try again.');
    }

    public function destroy(Request $request, User $user, InviteService $inviteService): RedirectResponse
    {
        if ($request->user()->is($user)) {
            return redirect()->route('users.index')
                ->with('error', 'You cannot remove yourself.');
        }

        $inviteService->signOutEverywhere($user);
        $user->delete();

        return redirect()->route('users.index')
            ->with('success', 'User removed.');
    }
}
