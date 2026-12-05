<?php

namespace App\Traits;

use Illuminate\Support\Facades\Log;

trait LogsExceptions
{
    /**
     * Simple logging for services (NO UI messages)
     */
    protected function logException(\Throwable $e, string $context, array $extra = []): void
    {
        Log::error("[Service] $context", array_merge([
            'service' => class_basename(static::class),
            'exception' => get_class($e),
            'message' => $e->getMessage(),
            'file' => $e->getFile(),
            'line' => $e->getLine(),
        ], $extra));
    }
}
