<?php

namespace App\Services;

use App\Exceptions\InviteEmailFailedException;
use App\Mail\InviteMail;
use App\Models\Invite;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Throwable;

class InviteService
{
    /**
     * Issue a fresh single-use invite link for the user and email it to them.
     *
     * Earlier unused invites for the user stop working. When requested, the
     * user's existing passkeys are deleted so they must register a new one.
     *
     * @throws InviteEmailFailedException after the invite is saved, when the email cannot be sent
     */
    public function issue(User $user, bool $revokeExistingPasskeys = false): string
    {
        $token = Str::random(64);

        DB::transaction(function () use ($user, $revokeExistingPasskeys, $token) {
            // Serialize with other invites for this user and with passkey
            // registration, which takes the same lock (EnsurePasskeyRegistrationAllowed).
            // SQLite ignores row locks; Postgres in production honors them.
            User::query()->whereKey($user->getKey())->lockForUpdate()->first();

            $user->invites()
                ->whereNull('used_at')
                ->whereNull('revoked_at')
                ->update(['revoked_at' => now()]);

            if ($revokeExistingPasskeys) {
                $this->signOutEverywhere($user);
                $user->passkeys()->delete();
            }

            $user->invites()->create([
                'token_hash' => Invite::hashToken($token),
                'expires_at' => now()->addHours(Invite::LIFETIME_HOURS),
            ]);
        });

        $url = route('invites.accept', $token);

        try {
            Mail::to($user)->send(new InviteMail($user, $url));
        } catch (Throwable $exception) {
            throw new InviteEmailFailedException('The invite email could not be sent.', $url, $exception);
        }

        return $url;
    }

    /**
     * End every existing session for the user, including "remember me" cookies,
     * so a lost or stolen device cannot stay signed in.
     */
    public function signOutEverywhere(User $user): void
    {
        $user->setRememberToken(Str::random(60));
        $user->save();

        if (config('session.driver') === 'database') {
            DB::connection(config('session.connection'))
                ->table(config('session.table'))
                ->where('user_id', $user->getKey())
                ->delete();
        }
    }

    /**
     * Create the user (or find them by email) and send them an invite.
     *
     * @return array{user: User, url: string}
     */
    public function inviteNewUser(string $email, string $name, bool $isAdmin = false): array
    {
        $user = User::firstOrNew(['email' => $email], ['name' => $name]);
        $user->is_admin = $user->is_admin || $isAdmin;
        $user->save();

        return [
            'user' => $user,
            'url' => $this->issue($user),
        ];
    }
}
