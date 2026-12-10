<?php

namespace App\Exceptions;

use Exception;

/**
 * Thrown when an uploaded or read recipe export is not usable. The message
 * is safe to show to the person importing.
 */
class InvalidRecipeArchiveException extends Exception {}
