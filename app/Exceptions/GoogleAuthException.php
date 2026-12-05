<?php

namespace App\Exceptions;

use Exception;

class GoogleAuthException extends Exception
{
    public array $meta = [];

    public function __construct($message = '', array $meta = [], $code = 0, ?\Throwable $previous = null)
    {
        $this->meta = $meta;
        parent::__construct($message, $code, $previous);
    }
}
