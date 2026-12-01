<?php

namespace App\Actions;

use App\Models\User;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Laravel\Passkeys\Actions\DeletePasskey;
use Laravel\Passkeys\Passkey;

class DeletePasskeyUnlessLast extends DeletePasskey
{
    /**
     * Delete the given passkey, refusing to remove the user's only one.
     *
     * The owner's row is locked while counting and deleting, so two concurrent
     * deletes cannot each see two passkeys and leave the user with none.
     * SQLite ignores row locks; Postgres in production honors them.
     *
     * @throws ValidationException
     */
    public function __invoke(Authenticatable $user, Passkey $passkey): void
    {
        DB::transaction(function () use ($user, $passkey) {
            $owner = User::query()->whereKey($passkey->user_id)->lockForUpdate()->firstOrFail();

            if ($owner->passkeys()->count() <= 1) {
                throw ValidationException::withMessages([
                    'passkey' => "You can't remove your only passkey. Add another one first.",
                ]);
            }

            parent::__invoke($user, $passkey);
        });
    }
}
