<?php

namespace App\Http\Middleware;

use App\Http\Controllers\Auth\InviteController;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsurePasskeySetUp
{
    /**
     * Keep signed-in users on the passkey setup page until they have a passkey
     * and any invite they arrived with has been completed.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($request->session()->has(InviteController::SESSION_KEY) || ! $user->hasPasskeysEnabled()) {
            return redirect()->route('passkey.setup');
        }

        return $next($request);
    }
}
