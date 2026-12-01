<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\Invite;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Inertia\Response;

class InviteController extends Controller
{
    /**
     * Session key holding the invite being completed by the signed-in user.
     */
    public const string SESSION_KEY = 'passkey_invite_id';

    /**
     * Shown when an invite link, or the session it opened, is no longer valid.
     */
    public const string INVALID_INVITE_MESSAGE = 'This invite link is invalid or has expired. Ask for a new one.';

    /**
     * Sign the invitee in and send them to create their first passkey.
     *
     * Someone already signed in as a different user is asked first, so opening
     * a link never silently switches accounts.
     *
     * The invite is only marked used once a passkey is registered, so a
     * cancelled registration leaves the link usable until it expires.
     */
    public function accept(Request $request, string $token): RedirectResponse|Response
    {
        $invite = Invite::findUsableByToken($token);

        if ($invite === null) {
            return $this->invalidInvite();
        }

        $currentUser = Auth::guard('web')->user();

        if ($currentUser !== null && ! $currentUser->is($invite->user)) {
            return Inertia::render('Auth/ConfirmInviteSwitch', [
                'currentUserName' => $currentUser->name,
                'currentUserEmail' => $currentUser->email,
                'inviteeName' => $invite->user->name,
                'inviteeEmail' => $invite->user->email,
                'confirmUrl' => route('invites.switch', $token),
            ]);
        }

        return $this->signInInvitee($request, $invite);
    }

    /**
     * Sign out the current user and continue with the invite, once they confirmed.
     */
    public function switchAccount(Request $request, string $token): RedirectResponse
    {
        $invite = Invite::findUsableByToken($token);

        if ($invite === null) {
            return $this->invalidInvite();
        }

        return $this->signInInvitee($request, $invite);
    }

    private function signInInvitee(Request $request, Invite $invite): RedirectResponse
    {
        if (Auth::guard('web')->check()) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        }

        Auth::guard('web')->login($invite->user);
        $request->session()->regenerate();
        $request->session()->put(self::SESSION_KEY, $invite->id);

        return redirect()->route('passkey.setup');
    }

    private function invalidInvite(): RedirectResponse
    {
        return redirect()->route('login')
            ->with('error', self::INVALID_INVITE_MESSAGE);
    }

    /**
     * Show the page where the user registers a passkey.
     */
    public function setup(): Response
    {
        return Inertia::render('Auth/SetupPasskey');
    }
}
