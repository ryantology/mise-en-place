<?php

namespace App\Http\Middleware;

use App\Http\Controllers\Auth\InviteController;
use App\Models\Invite;
use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

class EnsurePasskeyRegistrationAllowed
{
    /**
     * Allow passkey setup only for a session opened by a still-usable invite
     * for this user, or for a user who already has a passkey and no pending
     * invite. Anyone else is signed out, so a revoked or replaced invite (or
     * a stolen device whose passkeys were revoked) cannot register a passkey.
     *
     * The check and the request it guards run in one transaction that first
     * locks the user's row. Revoking passkeys (InviteService::issue) takes
     * the same lock, so a registration that started before a revocation
     * finishes first, and one that starts after re-checks and is refused.
     * SQLite ignores row locks; Postgres in production honors them.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $response = DB::transaction(function () use ($request, $next): ?Response {
            User::query()->whereKey($request->user()->getKey())->lockForUpdate()->first();

            return $this->isAllowed($request) ? $next($request) : null;
        });

        if ($response !== null) {
            return $response;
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
