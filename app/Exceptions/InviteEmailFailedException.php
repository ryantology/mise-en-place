<?php

namespace App\Exceptions;

use Exception;

/**
 * Thrown when an invite was saved but its email could not be sent.
 * The invite stays valid, so sending it again is safe.
 */
class InviteEmailFailedException extends Exception
{
    //
}
