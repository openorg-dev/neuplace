<?php

namespace App\Exceptions;

use Exception;

class GoogleReconnectRequiredException extends Exception
{
    public function __construct($message = 'Google account reconnection required.', $code = 0, ?\Throwable $previous = null)
    {
        parent::__construct($message, $code, $previous);
    }
}
