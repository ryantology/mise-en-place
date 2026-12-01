<?php

namespace App\Actions;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Validation\ValidationException;
use Laravel\Passkeys\Actions\DeletePasskey;
use Laravel\Passkeys\Passkey;

class DeletePasskeyUnlessLast extends DeletePasskey
{
    /**
     * Delete the given passkey, refusing to remove the user's only one.
     *
     * @throws ValidationException
     */
    public function __invoke(Authenticatable $user, Passkey $passkey): void
    {
        if ($passkey->user->passkeys()->count() <= 1) {
            throw ValidationException::withMessages([
                'passkey' => "You can't remove your only passkey. Add another one first.",
            ]);
        }

        parent::__invoke($user, $passkey);
    }
}
