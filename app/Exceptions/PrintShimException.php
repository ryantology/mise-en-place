<?php

namespace App\Exceptions;

use Exception;

/**
 * Thrown when a receipt cannot be delivered to a printer's print shim.
 * The message is safe to show to the user and never contains credentials.
 */
class PrintShimException extends Exception
{
    //
}
