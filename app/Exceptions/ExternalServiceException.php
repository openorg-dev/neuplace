<?php

namespace App\Exceptions;

class ExternalServiceException extends \RuntimeException
{
    public function __construct(
        string $message,
        public readonly int $httpStatus = 0,
        public readonly string $service = 'unknown',
    ) {
        parent::__construct($message);
    }
}
