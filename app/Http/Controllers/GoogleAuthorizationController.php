<?php

namespace App\Http\Controllers;

use App\Exceptions\GoogleAuthException;
use App\Exceptions\InvalidIntegrationTransitionException;
use App\Models\GoogleToken;
use App\Models\Integration;
use App\Services\AuthorizationService;
use App\Services\GoogleService;
use App\Services\NotificationService;
use Google\Service\Oauth2;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;

class GoogleAuthorizationController extends Controller
{
    protected AuthorizationService $authService;

    protected GoogleService $googleService;

    public function __construct(
        AuthorizationService $authService,
        GoogleService $googleService
    ) {
        $this->authService = $authService;
        $this->googleService = $googleService;
    }

    /**
     * Redirect to the Google OAuth consent screen.
     */
    public function redirectToGoogle(Request $request)
    {
        try {
            // Gmail access is read-only: only basic (gmail.readonly) or youtube scopes exist.
            $scopeType = $request->query('scope') === 'youtube' ? 'youtube' : 'basic';

            $scopes = match ($scopeType) {
                'youtube' => config('google.youtube_scopes'),
                default => config('google.basic_scopes'),
            };

            // The new grant replaces the stored token, so ask for YouTube again when it
            // is in use; otherwise reconnecting Gmail would silently drop that access.
            if ($scopeType === 'basic' && $this->usesYouTube((int) Auth::id())) {
                $scopes = array_merge($scopes, config('google.youtube_scopes'));
            }

            // Incremental authorization for YouTube (preserves existing Gmail permissions)
            if ($scopeType === 'youtube') {
                $this->authService->getClient()->setIncludeGrantedScopes(true);
            }

            $state = bin2hex(random_bytes(16));
            session([
                'oauth_state' => $state,
                'requested_scope_type' => $scopeType,
            ]);

            // Also store current path to redirect back if needed
            if ($request->has('redirect_to')) {
                $redirectTo = $request->query('redirect_to');
                $appUrl = config('app.url');

                // Security: Prevent Open Redirects
                // Must be a local path starting with '/' but NOT '//' (protocol-relative)
                // Using strict regex to ensure safe characters
                $isLocalPath = preg_match('/^\/[a-zA-Z0-9\-_\/]+$/', $redirectTo) && ! str_starts_with($redirectTo, '//');

                if ($isLocalPath) {
                    session(['oauth_redirect_back' => $redirectTo]);
                }
            }

            // Flush all session data to Redis BEFORE redirect to prevent race condition
            session()->save();

            $this->authService->getClient()->setState($state);

            return redirect()->away($this->authService->getAuthorizationUrl($scopes));
        } catch (\Exception $e) {
            Log::error('Google redirect failed', ['error' => $e->getMessage()]);

            return redirect()->back()->withErrors([
                'google' => __('Failed to initiate Google connection'),
            ]);
        }
    }

    private function usesYouTube(int $userId): bool
    {
        return Integration::where('user_id', $userId)
            ->where('provider', 'youtube')
            ->where('phase', '!=', Integration::PHASE_REVOKED)
            ->exists();
    }

    /**
     * Handle Google OAuth callback.
     */
    public function handleGoogleCallback(Request $request)
    {
        if (! Auth::check()) {
            return redirect()->route('login')->withErrors(['message' => 'Session expired. Please log in again.']);
        }

        $expectedState = session('oauth_state');
        $providedState = $request->input('state');

        if (empty($expectedState) || empty($providedState) || $providedState !== $expectedState) {
            $msg = 'Google OAuth state mismatch (CSRF protection). Session may have expired or was overwritten.';
            Log::warning($msg, [
                'ip' => $request->ip(),
                'expected_hash' => hash('sha256', $expectedState ?? ''),
                'actual_hash' => hash('sha256', $providedState ?? ''),
            ]);

            // Explicitly report to exception handler so we don't lose visibility
            report(new \Exception($msg));

            return redirect()->route('settings.index', ['page' => 'integrations'])->withErrors([
                'message' => __('Authentication session expired or state mismatch. Please try connecting again.'),
            ]);
        }

        try {
            $grantedScopes = $request->input('scope', '');
            $requestedType = session('requested_scope_type', 'basic');

            // Clear state after successful validation to prevent replay attacks
            session()->forget(['oauth_state', 'requested_scope_type']);

            // YouTube scope callback — separate flow
            if ($requestedType === 'youtube') {
                return $this->handleYouTubeCallback($request, $grantedScopes);
            }

            if (! str_contains($grantedScopes, 'https://www.googleapis.com/auth/gmail.readonly')) {
                Log::warning('Google OAuth scopes insufficient: missing readonly', ['scopes' => $grantedScopes]);

                return redirect()->route('updates.index')->withErrors([
                    'message' => __('Required Gmail permissions were not granted.'),
                ]);
            }

            $request->validate([
                'code' => 'required|string',
            ]);

            $token = $this->authService->fetchAndStoreTokens(
                $request->input('code'),
                Auth::id()
            );

            if (! $token) {
                return redirect()->route('updates.index')->withErrors([
                    'message' => __('Failed to store Google token'),
                ]);
            }

            // Smart Email Verification: If the connected Google account's email matches the user's unverified email, verify it automatically.
            $user = Auth::user();
            if ($user && is_null($user->email_verified_at) && $user->email === $token->google_email) {
                $user->markEmailAsVerified();
            }

            // Save granted scopes; catch prevents breaking Gmail flow if migration hasn't run yet.
            try {
                $scopeList = array_filter(explode(' ', $grantedScopes));
                $validScopes = array_merge(
                    config('google.basic_scopes', []),
                    config('google.youtube_scopes', []),
                    ['openid', 'https://www.googleapis.com/auth/userinfo.email', 'https://www.googleapis.com/auth/userinfo.profile']
                );
                $filteredScopes = array_values(array_intersect($scopeList, $validScopes));

                if (! empty($filteredScopes)) {
                    $token->update(['granted_scopes' => $filteredScopes]);
                }
            } catch (\Exception $e) {
                Log::warning('Could not save granted_scopes (migration pending?)', ['error' => $e->getMessage()]);
            }

            // If we weren't just escalating, start initialization
            $integration = Integration::firstOrNew([
                'user_id' => Auth::id(),
                'provider' => 'gmail',
            ]);

            if (! $integration->exists || in_array($integration->phase, [Integration::PHASE_PAUSED, Integration::PHASE_FAILED, Integration::PHASE_REVOKED])) {
                if (! $integration->exists) {
                    $integration->settings = config('integrations.gmail.categories') ? ['categories' => config('integrations.gmail.categories')] : null;
                    $integration->initializePhase(Integration::PHASE_PENDING, 'Waiting to start...');
                } else {
                    try {
                        $integration->transitionTo(Integration::PHASE_PENDING, 'Waiting to start...');
                    } catch (InvalidIntegrationTransitionException $e) {
                        Log::warning('Phase transition skipped: '.$e->getMessage());
                    }
                }
            }

            // Gmail is connected now, so the welcome alert's "connect Gmail" prompt is done.
            // A reconnect also resolves an earlier sync failure.
            $notifications = app(NotificationService::class);
            $notifications->markTypeAsRead(Auth::id(), 'auth.welcome');
            $notifications->markTypeAsRead(Auth::id(), 'integration.gmail.sync.failed');

            // Redirect back if we have a target, otherwise go to initialization
            $redirectBack = session()->pull('oauth_redirect_back');

            if ($redirectBack) {
                return redirect($redirectBack);
            }

            return redirect()->route('integrations.gmail');

        } catch (GoogleAuthException $e) {
            Log::error('Google auth failed', ['exception' => $e]);

            app(NotificationService::class)->notify(
                userId: Auth::id(),
                type: 'integration.google_sync.error',
                message: __('Connection Failed!'),
                meta: array_merge(['description' => __('Google connection failed. Please try again.')], $e->meta ?? []),
                dedupKey: 'google_auth_error',
                displayMode: 'alert',
                isDismissible: true
            );

            $redirectBack = session()->pull('oauth_redirect_back');

            return redirect($redirectBack ?? route('updates.index'));
        } catch (\Exception $e) {
            Log::critical('Unexpected Google error', [
                'exception' => $e,
            ]);

            app(NotificationService::class)->notify(
                userId: Auth::id(),
                type: 'integration.google_sync.error',
                message: 'System Error',
                meta: ['description' => __('A system error occurred during Google connection.')],
                dedupKey: 'google_auth_system_error',
                displayMode: 'alert',
                isDismissible: true
            );

            $redirectBack = session()->pull('oauth_redirect_back');

            return redirect($redirectBack ?? route('updates.index'));
        }
    }

    /**
     * YouTube OAuth callback after incremental authorization.
     */
    protected function handleYouTubeCallback(Request $request, string $grantedScopes)
    {
        if (! str_contains($grantedScopes, 'youtube.readonly')) {
            Log::warning('YouTube OAuth scope not granted', ['scopes' => $grantedScopes]);

            return redirect()->route('settings.index', ['page' => 'integrations'])->withErrors([
                'message' => __('YouTube permissions were not granted.'),
            ]);
        }

        $request->validate(['code' => 'required|string']);

        try {

            $tokenData = $this->authService->getClient()->fetchAccessTokenWithAuthCode(
                $request->input('code')
            );

            if (isset($tokenData['error'])) {
                throw new GoogleAuthException('YouTube OAuth error: '.$tokenData['error']);
            }

            $this->authService->getClient()->setAccessToken($tokenData);
            try {
                $oauth2 = new Oauth2($this->authService->getClient());
                $userInfo = $oauth2->userinfo->get();
                $googleEmail = $userInfo->email;

                if ($googleEmail) {
                    $existingToken = GoogleToken::where('google_email', $googleEmail)
                        ->where('user_id', '!=', Auth::id())
                        ->first();
                    if ($existingToken) {
                        throw new GoogleAuthException('This Google account is already connected to another user.');
                    }
                }
            } catch (\Google\Service\Exception $e) {
                Log::warning('YouTube OAuth userinfo fetch failed: '.$e->getMessage());
            } catch (GoogleAuthException $e) {
                throw $e;
            }

            $userId = Auth::id();
            $token = GoogleToken::firstOrNew(['user_id' => $userId]);

            $scopeList = array_filter(explode(' ', $grantedScopes));
            $validScopes = array_merge(
                config('google.basic_scopes', []),
                config('google.youtube_scopes', []),
                ['openid', 'https://www.googleapis.com/auth/userinfo.email', 'https://www.googleapis.com/auth/userinfo.profile']
            );
            $filteredScopes = array_intersect($scopeList, $validScopes);
            $token->granted_scopes = array_values(array_unique(array_merge($token->granted_scopes ?? [], $filteredScopes)));

            if (! empty($tokenData['refresh_token'])) {
                $token->refresh_token = $tokenData['refresh_token'];
            }

            $token->expires_at = now()->addSeconds($tokenData['expires_in'] ?? 3600);
            $token->valid = true;
            $token->reconnect_required = false;
            $token->save();

            $this->authService->getClient()->setAccessToken($tokenData);
            $this->authService->cacheAccessToken(
                $userId,
                $tokenData['access_token'],
                ($tokenData['expires_in'] ?? 3600) - 60
            );

            Log::info("YouTube OAuth completed for user {$userId}");

            $youtubeIntegration = Integration::firstOrNew([
                'user_id' => $userId,
                'provider' => 'youtube',
            ]);

            if (! $youtubeIntegration->exists || in_array($youtubeIntegration->phase, [Integration::PHASE_PAUSED, Integration::PHASE_FAILED, Integration::PHASE_REVOKED])) {
                if (! $youtubeIntegration->exists) {
                    $youtubeIntegration->initializePhase(Integration::PHASE_PENDING, 'Waiting for subscription import...');
                } else {
                    try {
                        $youtubeIntegration->transitionTo(Integration::PHASE_PENDING, 'Waiting for subscription import...');
                    } catch (InvalidIntegrationTransitionException $e) {
                        Log::warning('Phase transition skipped: '.$e->getMessage());
                    }
                }
            }

            // Notification removed to prevent double-notification. ProcessYouTubeImport job will notify on completion.

            // Redirect to the extracting flow instead of the settings page
            return redirect()->route('integrations.youtube');
        } catch (GoogleAuthException $e) {
            Log::error('YouTube auth failed', ['exception' => $e]);

            return redirect()->route('settings.index', ['page' => 'integrations'])->withErrors([
                'message' => $e->getMessage(),
            ]);
        } catch (\Exception $e) {
            Log::error('Unexpected YouTube auth error', ['exception' => $e->getMessage()]);

            return redirect()->route('settings.index', ['page' => 'integrations'])->withErrors([
                'message' => __('An error occurred while connecting YouTube.'),
            ]);
        }
    }

    /**
     * Disconnect Google account and revoke permissions.
     */
    public function disconnect()
    {
        try {
            $this->authService->revokeToken(Auth::id());

            // Revoke all integrations for the user
            Integration::revokeAllForUser(Auth::id());
            // 🔔 Trigger Success Notification (Notice Mode)
            app(NotificationService::class)->notify(
                userId: Auth::id(),
                type: 'integration.google.disconnected',
                message: 'Google Disconnected',
                meta: ['description' => 'Your Google account has been securely disconnected.'],
                dedupKey: 'google_auth_disconnect',
                displayMode: 'notice',
                isDismissible: true
            );

            return redirect()->route('updates.index')->with('success', __('Google account disconnected successfully.'));
        } catch (\Exception $e) {
            Log::error('Google disconnect failed', ['error' => $e->getMessage()]);

            return redirect()->back()->withErrors([
                'message' => __('Failed to disconnect Google account.'),
            ]);
        }
    }
}
