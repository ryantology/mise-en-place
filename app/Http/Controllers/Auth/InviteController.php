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
     * The invite is only marked used once a passkey is registered, so a
     * cancelled registration leaves the link usable until it expires.
     */
    public function accept(Request $request, string $token): RedirectResponse
    {
        $invite = Invite::findUsableByToken($token);

        if ($invite === null) {
            return redirect()->route('login')
                ->with('error', self::INVALID_INVITE_MESSAGE);
        }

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

    /**
     * Show the page where the user registers a passkey.
     */
    public function setup(): Response
    {
        return Inertia::render('Auth/SetupPasskey');
    }
}
