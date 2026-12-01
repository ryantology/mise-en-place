<?php

namespace App\Exceptions;

use Exception;
use Throwable;

/**
 * Thrown when an invite was saved but its email could not be sent.
 * The invite stays valid, so sending it again is safe.
 *
 * The invite URL is a bearer credential: hand it to the person who issued
 * the invite, but never log or report it.
 */
class InviteEmailFailedException extends Exception
{
    public function __construct(
        string $message,
        public readonly string $inviteUrl,
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, previous: $previous);
    }
}
