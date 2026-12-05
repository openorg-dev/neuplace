<?php

namespace App\Exceptions;

use RuntimeException;

class InvalidIntegrationTransitionException extends RuntimeException
{
    public function __construct(string $from, string $to, int $integrationId)
    {
        parent::__construct(
            "Invalid integration phase transition: [{$from}] → [{$to}] on Integration#{$integrationId}"
        );
    }
}
