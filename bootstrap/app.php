<?php

use App\Http\Middleware\CheckSyncPermission;
use App\Http\Middleware\EnsureAllowedCeEmail;
use App\Http\Middleware\EnsureAutoTagging;
use App\Http\Middleware\SecurityHeaders;
use App\Services\NotificationService;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\Request;
use Spatie\Csp\AddCspHeaders;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        channels: __DIR__.'/../routes/channels.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {
        // Global, not in the web group: router errors (404/405) and CSRF failures
        // never reach group middleware and would otherwise go out without headers.
        $middleware->append([
            SecurityHeaders::class,
            AddCspHeaders::class,
        ]);

        $middleware->appendToGroup('web', EnsureAllowedCeEmail::class);

        $middleware->alias([
            'sync' => CheckSyncPermission::class,
            'auto-tagging' => EnsureAutoTagging::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions) {
        $exceptions->render(function (ThrottleRequestsException $e, Request $request) {
            if (! $request->expectsJson() && ! $request->is('api/*')) {
                if ($request->user()) {
                    app(NotificationService::class)->notify(
                        userId: $request->user()->id,
                        type: 'system_health.rate_limited',
                        message: 'Rate Limit Reached',
                        meta: ['description' => 'You are making too many requests. Please wait a moment.'],
                        dedupKey: 'throttle_global_'.$request->user()->id,
                        displayMode: 'notice',
                        isDismissible: true
                    );
                }

                // Prevent infinite redirect loops by aborting with 429, which will
                // render Laravel's default 429 error page correctly.
                abort(429, 'Too many requests. Please wait a minute before trying again.');
            }
        });
    })
    ->create();
