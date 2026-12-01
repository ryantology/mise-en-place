<?php

namespace App\Exceptions;

use Exception;

/**
 * Thrown when Claude declines to process a recipe (stop reason "refusal").
 * Retrying the same content will not help, so callers should tell the user that.
 */
class RecipeRefusedException extends Exception
{
    public function __construct()
    {
        parent::__construct('Claude declined to process this recipe content.');
    }
}
