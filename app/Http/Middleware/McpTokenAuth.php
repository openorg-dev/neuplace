<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Mcp\McpScope;
use App\Models\McpToken;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Symfony\Component\HttpFoundation\Response;

class McpTokenAuth
{
    private const AUTH_FAIL_LIMIT = 10;

    private const TOKEN_LIMIT = 60;

    private const WINDOW_SECONDS = 60;

    public function handle(Request $request, Closure $next): Response
    {
        if (! config('neuplace.mcp', true)) {
            return response('', 404);
        }

        $presentedToken = $this->extractBearerToken($request);
        $failKey = 'mcp:auth-fail:'.($request->ip() ?? 'unknown').':'.hash('sha256', $presentedToken ?? '');

        if (RateLimiter::tooManyAttempts($failKey, self::AUTH_FAIL_LIMIT)) {
            return response()->json(['error' => 'Too many requests.'], 429, [
                'Retry-After' => (string) RateLimiter::availableIn($failKey),
            ]);
        }

        if ($presentedToken === null || $presentedToken === '') {
            return $this->unauthorized($failKey);
        }

        $presentedHash = McpToken::hashSecret($presentedToken);

        $token = McpToken::query()
            ->with('user')
            ->where('token_hash', $presentedHash)
            ->first();

        if (
            ! $token instanceof McpToken
            || ! hash_equals($token->token_hash, $presentedHash)
            || ! $token->isActive()
            || ! EnsureAllowedCeEmail::isAllowedUser($token->user)
            // MCP is the install owner's, like the System settings page that manages it.
            || ! Gate::forUser($token->user)->allows('ce-admin')
        ) {
            return $this->unauthorized($failKey);
        }

        $tokenKey = 'mcp:token:'.$token->id;

        if (RateLimiter::tooManyAttempts($tokenKey, self::TOKEN_LIMIT)) {
            return response()->json(['error' => 'Too many requests.'], 429, [
                'Retry-After' => (string) RateLimiter::availableIn($tokenKey),
            ]);
        }

        RateLimiter::hit($tokenKey, self::WINDOW_SECONDS);

        if ($token->last_used_at === null || $token->last_used_at->lte(now()->subMinute())) {
            $token->forceFill(['last_used_at' => now()])->saveQuietly();
        }

        app()->instance(McpScope::class, new McpScope(
            userId: $token->user_id,
            collections: is_array($token->collections) ? $token->collections : [],
            includeEmailText: (bool) $token->include_email_text,
            autoTaggingEnabled: $token->user->usesAutoTagging(),
        ));

        return $next($request);
    }

    private function extractBearerToken(Request $request): ?string
    {
        $header = $request->header('Authorization');

        if (! is_string($header)) {
            return null;
        }

        if (preg_match('/^Bearer\s+(\S+)$/i', trim($header), $matches) !== 1) {
            return null;
        }

        return $matches[1];
    }

    private function unauthorized(string $failKey): Response
    {
        RateLimiter::hit($failKey, self::WINDOW_SECONDS);

        return response()->json(['error' => 'Unauthorized.'], 401);
    }
}
