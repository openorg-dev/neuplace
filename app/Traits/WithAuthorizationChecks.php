<?php

namespace App\Traits;

use App\Exceptions\RateLimitException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;

trait WithAuthorizationChecks
{
    protected function ensureUserIsAuthenticated(): void
    {
        if (! auth()->check()) {
            throw new AuthenticationException('User must be logged in.');
        }
    }

    protected function checkRateLimit(string $key, int $maxAttempts = 10, int $decaySeconds = 60, $contextId = null): void
    {
        $this->ensureUserIsAuthenticated();

        $user = auth()->user();
        $contextPart = $contextId ? ":{$contextId}" : '';
        $rateLimitKey = "{$key}:{$user->id}{$contextPart}";

        if (RateLimiter::tooManyAttempts($rateLimitKey, $maxAttempts)) {
            $seconds = RateLimiter::availableIn($rateLimitKey);
            throw new RateLimitException('Too many attempts. Please try again later.', $seconds);
        }

        RateLimiter::hit($rateLimitKey, $decaySeconds);
    }

    protected function authorizeActionWithRateLimit(
        string $modelClass,
        $modelId = null,
        string $rateLimitKey = '',
        string $action = 'update',
        int $maxAttempts = 10
    ): void {
        if ($rateLimitKey) {
            $this->checkRateLimit($rateLimitKey, $maxAttempts, 60, $modelId);
        }

        $this->authorizeAction($modelClass, $modelId, $action);
    }

    protected function authorizeAction(string $modelClass, $modelId = null, string $action = 'update'): void
    {

        $this->ensureUserIsAuthenticated();
        $user = auth()->user();

        $query = in_array(SoftDeletes::class, class_uses_recursive($modelClass))
          ? $modelClass::withTrashed()
          : $modelClass::query();

        $model = $modelId
          ? $query->find($modelId) ?? throw new ModelNotFoundException('Resource not found')
          : $modelClass;

        if ($user->cannot($action, $model)) {
            throw new AuthorizationException('Unauthorized action');
        }

    }

    public function authorizeOrFail(string $ability, mixed $model = null, array $context = []): void
    {
        try {
            if ($model) {
                $isAllowed = Gate::allows($ability, $model);
            } else {
                $isAllowed = Gate::allows($ability);
            }

            if (! $isAllowed) {
                throw new AuthorizationException("User is not authorized to perform [{$ability}] on model.");
            }
        } catch (\Throwable $e) {
            if (method_exists($this, 'handleException')) {
                $this->handleException($e, 'Authorization failed', $context);
            } else {
                Log::error('Authorization failed', array_merge([
                    'exception' => get_class($e),
                    'message' => $e->getMessage(),
                ], $context));
            }
            throw $e;
        }
    }

    // Silent version
    public function authorizeOrReturn(string $ability, mixed $model = null, array $context = []): bool
    {
        try {
            if ($model) {
                if (! Gate::allows($ability, $model)) {
                    return false;
                }
            } else {
                if (! Gate::allows($ability)) {
                    return false;
                }
            }

            return true;
        } catch (\Throwable $e) {
            $this->handleException($e, 'Authorization failed', $context);

            return false;
        }
    }
}
