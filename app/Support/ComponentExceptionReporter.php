<?php

namespace App\Support;

class ComponentExceptionReporter
{
    /**
     * @var (callable(\Throwable, string, string, string, array<string, mixed>): void)|null
     */
    private static $exceptionReporter = null;

    /**
     * @var (callable(string, string, array<string, mixed>, ?string): void)|null
     */
    private static $warningReporter = null;

    public static function reportExceptionsUsing(?callable $callback): void
    {
        self::$exceptionReporter = $callback;
    }

    public static function reportWarningsUsing(?callable $callback): void
    {
        self::$warningReporter = $callback;
    }

    public static function hasExceptionReporter(): bool
    {
        return self::$exceptionReporter !== null;
    }

    public static function hasWarningReporter(): bool
    {
        return self::$warningReporter !== null;
    }

    /**
     * @param  array<string, mixed>  $extra
     */
    public static function reportException(\Throwable $e, string $category, string $component, string $context, array $extra = []): void
    {
        if (self::$exceptionReporter !== null) {
            (self::$exceptionReporter)($e, $category, $component, $context, $extra);
        }
    }

    /**
     * @param  array<string, mixed>  $context
     */
    public static function reportWarning(string $component, string $message, array $context = [], ?string $fingerprint = null): void
    {
        if (self::$warningReporter !== null) {
            (self::$warningReporter)($component, $message, $context, $fingerprint);
        }
    }
}
