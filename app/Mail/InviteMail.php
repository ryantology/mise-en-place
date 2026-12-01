<?php

namespace App\Mail;

use App\Models\Invite;
use App\Models\User;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * Sent synchronously on purpose: queued work would keep the hosted app awake.
 */
class InviteMail extends Mailable
{
    public function __construct(
        public User $user,
        public string $url,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: 'Your invite to '.config('app.name'),
        );
    }

    public function content(): Content
    {
        return new Content(
            markdown: 'mail.invite',
            with: [
                'lifetimeHours' => Invite::LIFETIME_HOURS,
            ],
        );
    }
}
