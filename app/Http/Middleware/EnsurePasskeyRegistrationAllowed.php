<?php

namespace App\Http\Middleware;

use App\Http\Controllers\Auth\InviteController;
use App\Models\Invite;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnsurePasskeyRegistrationAllowed
{
    /**
     * Allow passkey setup only for a session opened by a still-usable invite
     * for this user, or for a user who already has a passkey and no pending
     * invite. Anyone else is signed out, so a revoked or replaced invite (or
     * a stolen device whose passkeys were revoked) cannot register a passkey.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if ($this->isAllowed($request)) {
            return $next($request);
        }

        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        if ($request->expectsJson()) {
            return response()->json(['message' => InviteController::INVALID_INVITE_MESSAGE], Response::HTTP_FORBIDDEN);
        }

        return redirect()->route('login')->with('error', InviteController::INVALID_INVITE_MESSAGE);
    }

    private function isAllowed(Request $request): bool
    {
        $user = $request->user();
        $inviteId = $request->session()->get(InviteController::SESSION_KEY);

        if ($inviteId === null) {
            return $user->hasPasskeysEnabled();
        }

        $invite = Invite::query()
            ->whereKey($inviteId)
            ->where('user_id', $user->getKey())
            ->first();

        return $invite !== null && $invite->isUsable();
    }
}
