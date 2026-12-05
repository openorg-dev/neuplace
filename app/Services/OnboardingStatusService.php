<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\Cache;

/**
 * Service for checking user onboarding status, particularly for Google token integration.
 */
class OnboardingStatusService
{
    /**
     * Determine if the user is newly onboarded (no Google token at all).
     */
    public static function isNewUser(): bool
    {
        return auth()->check() && auth()->user()->googleToken === null;
    }

    /**
     * Determine if the authenticated user has a connected Google token.
     */
    public static function hasGoogleToken(): bool
    {
        return auth()->check() && auth()->user()->googleToken !== null;
    }

    /**
     * Check if the authenticated user's Google token is valid (not expired and structurally valid).
     */
    public static function isGoogleTokenValid(): bool
    {
        $user = auth()->user();
        if (! $user || ! $user->googleToken) {
            return false;
        }

        $token = $user->googleToken;

        // Connection is considered valid as long as it's structurally valid and doesn't require reconnect
        // Transient expiration is handled silently by the AuthorizationService
        return $token->isValid() && ! $token->reconnect_required;
    }

    /**
     * Check if the authenticated user's Google token is invalid (either expired or structurally invalid).
     */
    public static function isGoogleTokenInvalid(): bool
    {
        $user = auth()->user();
        if (! $user || ! $user->googleToken) {
            return true;
        }

        $token = $user->googleToken;

        return ! $token->isValid() || $token->reconnect_required;
    }

    /**
     * Clear any cached onboarding status for the given user.
     */
    public static function clearGoogleTokenCache(int $userId): void
    {
        Cache::forget("user:{$userId}:has_google_token");
    }
}
