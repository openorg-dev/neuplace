<?php

namespace App\Exceptions;

use RuntimeException;

class RateLimitException extends RuntimeException
{
    protected int $secondsUntilRetry;

    public function __construct(string $message = '', int $secondsUntilRetry = 0, int $code = 0, ?\Throwable $previous = null)
    {
        parent::__construct($message, $code, $previous);
        $this->secondsUntilRetry = $secondsUntilRetry;
    }

    public function getSecondsUntilRetry(): int
    {
        return $this->secondsUntilRetry;
    }
}
