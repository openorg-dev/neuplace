<?php

namespace App\Traits;

use App\Support\ComponentExceptionReporter;
use Illuminate\Support\Facades\Log;

trait HandlesComponentExceptions
{
    /* =========================
       |  EXCEPTION HANDLING
       * ========================= */

    protected function handleException(
        \Throwable $e,
        string $context,
        array $extra = [],
        ?string $baseType = null,
        ?string $overrideMessage = null
    ): void {
        $category = $this->categorizeException($e);

        // Local log
        Log::error("[$category] $context", array_merge([
            'component' => static::class,
            'user_id' => auth()->id(),
            'exception' => get_class($e),
            'message' => $e->getMessage(),
        ], $extra));

        // External error reporter hook
        if (ComponentExceptionReporter::hasExceptionReporter()) {
            ComponentExceptionReporter::reportException($e, $category, class_basename(static::class), $context, $extra);
        }

        // 1) Determine state
        $state = match ($category) {
            'rate_limit' => 'rate_limited',
            default => 'failed',
        };

        // 2) Determine message
        $message = $overrideMessage ?? $this->friendlyErrorMessage($category);

        // 3) Handle rate limit meta
        if ($e instanceof \App\Exceptions\RateLimitException) {
            $extra['retry_after'] = $e->getSecondsUntilRetry();
            $message .= ' (Try again in '.$extra['retry_after'].' seconds)';
        }

        // 4) Notify
        $notificationType = $baseType ? "{$baseType}.{$state}" : 'system.error';

        $this->dispatchUserError($notificationType, $message, $extra);
    }

    /* =========================
       |  WARNINGS / ANOMALIES
       * ========================= */

    protected function logWarning(
        string $message,
        array $context = [],
        ?string $fingerprint = null
    ): void {
        Log::warning($message, array_merge([
            'component' => static::class,
            'user_id' => auth()->id(),
        ], $context));

        if (ComponentExceptionReporter::hasWarningReporter()) {
            ComponentExceptionReporter::reportWarning(class_basename(static::class), $message, $context, $fingerprint);
        }
    }

    /* =========================
       |  HELPERS
       * ========================= */

    protected function categorizeException(\Throwable $e): string
    {
        return match (true) {
            $e instanceof \Illuminate\Auth\Access\AuthorizationException => 'authorization',
            $e instanceof \App\Exceptions\RateLimitException => 'rate_limit',
            $e instanceof \Illuminate\Database\Eloquent\ModelNotFoundException => 'not_found',
            $e instanceof \Illuminate\Database\QueryException => 'database',
            $e instanceof \DomainException => 'domain',
            $e instanceof \RuntimeException => 'runtime',
            default => 'general',
        };
    }

    protected function friendlyErrorMessage(string $category): string
    {
        return match ($category) {
            'authorization' => 'You are not authorized to perform this action.',
            'rate_limit' => 'Too many attempts.',
            'not_found' => 'The requested resource could not be found.',
            'database' => 'A database error occurred.',
            'domain' => 'This action cannot be completed at this time.',
            'runtime' => 'A system error occurred.',
            default => 'An unexpected error occurred. Please try again.',
        };
    }

    protected function dispatchUserError(string $type, string $message, array $meta = []): void
    {
        try {
            if (method_exists($this, 'notifyUser')) {
                $this->notifyUser(
                    type: $type,
                    message: $message,
                    meta: $meta,
                    displayMode: 'toast'
                );
            } else {
                app(\App\Services\NotificationService::class)->notify(
                    userId: auth()->id(),
                    type: $type,
                    message: $message,
                    meta: $meta,
                    displayMode: 'toast'
                );
            }
        } catch (\Throwable $ignored) {
            Log::warning('[ui.error.dispatch.failed]', [
                'type' => $type,
                'error' => $ignored->getMessage(),
            ]);
        }
    }
}
