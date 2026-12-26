<?php

namespace App\Services;

use App\Exceptions\GoogleAuthException;
use App\Exceptions\GoogleReconnectRequiredException;
use App\Models\GoogleToken;
use App\Services\Encryption\GoogleTokenEncrypter;
use Google\Client as GoogleClient;
use Google\Service\Gmail;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

class AuthorizationService
{
    protected GoogleClient $client;

    public function __construct()
    {
        $this->client = app(GoogleClient::class);

        $this->client->setClientId(config('google.client_id'));
        $this->client->setClientSecret(config('google.client_secret'));
        $this->client->setRedirectUri(route('google.callback'));

        $this->client->setAccessType('offline');
        $this->client->setPrompt('consent');

        // Default to basic scopes, can be overridden via setScopes()
        $this->client->setScopes(config('google.basic_scopes'));
    }

    public function getClient(): GoogleClient
    {
        return $this->client;
    }

    /**
     * Generate the Google OAuth authorization URL.
     */
    public function getAuthorizationUrl(?array $scopes = null): string
    {
        if ($scopes) {
            $this->client->setScopes($scopes);
        }

        return $this->client->createAuthUrl();
    }

    /**
     * Exchange the callback authorization code for access and refresh tokens.
     */
    public function fetchAndStoreTokens(string $code, int $userId)
    {
        try {
            $tokenData = $this->client->fetchAccessTokenWithAuthCode($code);

            if (isset($tokenData['error'])) {
                throw new GoogleAuthException('Google OAuth error: '.$tokenData['error']);
            }

            // Temporarily set token to fetch the user's profile and email
            $this->client->setAccessToken($tokenData);
            $service = new Gmail($this->client);
            $googleEmail = $service->users->getProfile('me')->getEmailAddress();

            // Enforce Google Account Uniqueness
            $existingToken = GoogleToken::where('google_email', $googleEmail)
                ->where('user_id', '!=', $userId)
                ->first();

            if ($existingToken) {
                throw new GoogleAuthException(
                    'This Google account is already connected to another user.',
                    [
                        'sync_email' => $googleEmail,
                        'description' => __('This Google account is already connected to another user.'),
                    ]
                );
            }

            $updateData = [
                'google_email' => $googleEmail,
                'expires_at' => now()->addSeconds($tokenData['expires_in'] ?? 3600),
                'valid' => true,
                'reconnect_required' => false,
                'last_error' => null,
            ];

            if (! empty($tokenData['refresh_token'])) {
                $updateData['refresh_token'] = $tokenData['refresh_token']; // Mutator handles isolated encryption
            }

            $token = GoogleToken::updateOrCreate(
                ['user_id' => $userId],
                $updateData
            );

            // Store access token in Redis (TTL: expires_in - 60s)
            $this->storeAccessTokenInCache($userId, $tokenData['access_token'], ($tokenData['expires_in'] ?? 3600) - 60);

            // Clear token cache if needed
            OnboardingStatusService::clearGoogleTokenCache($userId);

            return $token;
        } catch (\Google\Service\Exception $e) {
            Log::error("Google OAuth fetch failed for user {$userId}: ".$e->getMessage());
            throw new GoogleAuthException('Google OAuth failed: '.$e->getMessage());
        } catch (GoogleAuthException $e) {
            // Re-throw our custom exception to preserve the original message
            throw $e;
        } catch (\Exception $e) {
            Log::error("Unexpected error in fetchAndStoreTokens for user {$userId}: ".$e->getMessage());
            throw new GoogleAuthException('Unexpected error in token exchange');
        }
    }

    /**
     * Revoke the token with Google and clean up local records.
     */
    public function revokeToken(int $userId): bool
    {
        // Security check: a user may only revoke their own token (or admin if authorized)
        if (auth()->check() && auth()->id() !== $userId) {
            Log::warning('Unauthorized token revocation attempt by User '.auth()->id()." for User {$userId}");
            throw new GoogleAuthException('Unauthorized to revoke this token.');
        }

        $token = GoogleToken::where('user_id', $userId)->first();

        if ($token) {
            try {
                // Revoke refresh token with Google if present
                if (! $token->refresh_token) {
                    Log::warning("No refresh token to revoke at Google for User {$userId}; the grant may stay active");
                } elseif (! $this->client->revokeToken($token->refresh_token)) {
                    Log::warning("Google did not confirm token revocation for User {$userId}");
                }

                // Delete local record
                $token->delete();

            } catch (\Exception $e) {
                Log::error("Error revoking Google token for User {$userId}: ".$e->getMessage());
                // Continue local cleanup even if Google revocation fails
                $token->delete();
            }
        }

        // Clear Redis cache
        Cache::forget($this->getCacheKey($userId));
        OnboardingStatusService::clearGoogleTokenCache($userId);

        return true;
    }

    /**
     * Refresh the access token if expired.
     */
    public function refreshToken(int $userId): ?GoogleToken
    {
        $token = GoogleToken::where('user_id', $userId)->first();

        if (! $token || ! $token->refresh_token) {
            throw new GoogleAuthException("No refresh_token for User {$userId}.");
        }

        // Check Redis cache first
        $encryptedToken = Cache::get($this->getCacheKey($userId));

        if ($encryptedToken) {
            $accessToken = app(GoogleTokenEncrypter::class)->decrypt($encryptedToken);
            if ($accessToken) {
                $this->client->setAccessToken([
                    'access_token' => $accessToken,
                    'refresh_token' => $token->refresh_token,
                    'expires_in' => $token->expires_at->timestamp - now()->timestamp,
                ]);

                return $token;
            }
        }

        try {
            return Cache::lock("google_token_refresh_lock:{$userId}", 10)->block(10, function () use ($userId, $token) {
                // Double-check cache inside the lock in case another process already refreshed it
                $encryptedToken = Cache::get($this->getCacheKey($userId));
                $accessToken = null;
                if ($encryptedToken) {
                    try {
                        $accessToken = app(GoogleTokenEncrypter::class)->decrypt($encryptedToken);
                    } catch (\Exception $e) {
                        Log::warning("Token decryption failed for user {$userId} during refresh lock check.");
                    }
                }

                if ($accessToken) {
                    $this->client->setAccessToken([
                        'access_token' => $accessToken,
                        'refresh_token' => $token->refresh_token,
                        'expires_in' => $token->expires_at->timestamp - now()->timestamp,
                    ]);

                    return $token;
                }

                Log::debug("Refreshing Google access token for user: {$userId}");

                $newToken = $this->client->fetchAccessTokenWithRefreshToken($token->refresh_token);

                if (! $newToken || isset($newToken['error'])) {
                    Log::error("Google Token Refresh Error for User {$userId}", ['response' => $newToken]);
                    $this->handleAuthError($token, $newToken ?? ['error' => 'empty_response']);
                }

                $this->storeAccessTokenInCache($userId, $newToken['access_token'], ($newToken['expires_in'] ?? 3600) - 60);

                $this->client->setAccessToken($newToken);

                $token->update([
                    'expires_at' => now()->addSeconds($newToken['expires_in'] ?? 3600),
                    'valid' => true,
                    'reconnect_required' => false,
                ]);

                return $token->fresh();
            });
        } catch (LockTimeoutException $e) {
            Log::error("Lock timeout while waiting for token refresh for user {$userId}");
            throw new GoogleAuthException('Token refresh timeout.');
        } catch (\Exception $e) {
            if ($e instanceof GoogleReconnectRequiredException) {
                throw $e;
            }

            Log::error("Unexpected error during token refresh for user {$userId}: ".$e->getMessage());
            throw new GoogleAuthException('Token refresh failed.');
        }
    }

    /**
     * Store the access token in Redis cache.
     */
    protected function storeAccessTokenInCache(int $userId, string $accessToken, int $ttl): void
    {
        $encrypted = app(GoogleTokenEncrypter::class)->encrypt($accessToken);
        Cache::put($this->getCacheKey($userId), $encrypted, $ttl);
    }

    /**
     * Public wrapper to cache an access token externally (e.g. YouTube incremental OAuth).
     */
    public function cacheAccessToken(int $userId, string $accessToken, int $ttlSeconds): void
    {
        $this->storeAccessTokenInCache($userId, $accessToken, $ttlSeconds);
    }

    /**
     * Hash the cache key so it is not predictable.
     */
    protected function getCacheKey(int $userId): string
    {
        return hash('sha256', "google_access_token_{$userId}_".config('app.key'));
    }

    /**
     * Handle authorization errors and mark the user as needing reconnect if necessary.
     */
    protected function handleAuthError(GoogleToken $token, array $errorData): void
    {
        $error = $errorData['error'] ?? 'unknown_error';
        $description = $errorData['error_description'] ?? 'No description provided';

        Log::warning("Google Auth Error for User {$token->user_id}: {$error} - {$description}");

        if (in_array($error, ['invalid_grant', 'access_denied', 'unauthorized_client'])) {
            $token->update([
                'reconnect_required' => true,
                'valid' => false,
                'last_error' => $error,
            ]);

            throw new GoogleReconnectRequiredException("Google connection lost: {$error}");
        }

        throw new GoogleAuthException("Google refresh error: {$error}");
    }
}
