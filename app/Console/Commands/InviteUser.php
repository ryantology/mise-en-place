<?php

namespace App\Console\Commands;

use App\Models\Invite;
use App\Models\User;
use App\Services\InviteService;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('user:invite {email} {name} {--admin : Make the user an administrator} {--revoke-existing : Delete the user\'s existing passkeys}')]
#[Description('Email a single-use invite link so a user can set up a passkey')]
class InviteUser extends Command
{
    public function handle(InviteService $inviteService): int
    {
        $email = $this->argument('email');
        $isAdmin = (bool) $this->option('admin');
        $existingUser = User::where('email', $email)->first();

        if ($existingUser === null) {
            $url = $inviteService->inviteNewUser($email, $this->argument('name'), $isAdmin)['url'];
        } else {
            if ($isAdmin && ! $existingUser->is_admin) {
                $existingUser->is_admin = true;
                $existingUser->save();
            }

            $url = $inviteService->issue($existingUser, (bool) $this->option('revoke-existing'));
        }

        $this->info('Invite sent to '.$email.'. The link expires in '.Invite::LIFETIME_HOURS.' hours:');
        $this->line($url);

        return self::SUCCESS;
    }
}
