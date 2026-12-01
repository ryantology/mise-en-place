<?php

namespace App\Listeners;

use App\Http\Controllers\Auth\InviteController;
use App\Models\Invite;
use Illuminate\Contracts\Session\Session;
use Laravel\Passkeys\Events\PasskeyRegistered;

class ConsumePasskeyInvite
{
    public function __construct(private Session $session) {}

    /**
     * Mark the invite in the session as used once its owner registers a passkey.
     */
    public function handle(PasskeyRegistered $event): void
    {
        $inviteId = $this->session->get(InviteController::SESSION_KEY);

        if ($inviteId === null) {
            return;
        }

        $invite = Invite::query()
            ->whereKey($inviteId)
            ->where('user_id', $event->user->getAuthIdentifier())
            ->first();

        if ($invite === null) {
            return;
        }

        $invite->update(['used_at' => now()]);
        $this->session->forget(InviteController::SESSION_KEY);
    }
}
