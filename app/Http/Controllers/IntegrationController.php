<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class IntegrationController extends Controller
{
    public function show(Request $request)
    {
        if ($request->has('test') || $request->has('step')) {
            $isFirstTime = true;

            return view('integrations.gmail.gmail-import', compact('isFirstTime'));
        }

        if (\App\Services\OnboardingStatusService::isGoogleTokenInvalid()) {
            return redirect()->route('welcome')->withErrors([
                'message' => __('Please connect your Google account before initialization.'),
            ]);
        }

        $gmailIntegration = \App\Models\Integration::where('user_id', Auth::id())
            ->where('provider', 'gmail')
            ->first();

        $googleToken = \App\Models\GoogleToken::where('user_id', Auth::id())->first();
        $googleEmail = $googleToken ? $googleToken->google_email : Auth::user()->email;

        $doneInits = \App\Models\Integration::where('user_id', Auth::id())
            ->where('provider', 'gmail')
            ->where('phase', 'done')
            ->count();
        $isFirstTime = $doneInits === 0;

        if ($gmailIntegration && $gmailIntegration->phase === 'done') {
            return redirect()->route('updates.index');
        }

        return view('integrations.gmail.gmail-import', compact('isFirstTime', 'googleEmail'));
    }

    public function initialize(\App\Contracts\IntegrationServiceInterface $integrationService)
    {
        if (\App\Services\OnboardingStatusService::isGoogleTokenInvalid()) {
            return response()->json([
                'success' => false,
                'message' => __('Google connection required.'),
            ], 403);
        }

        $user = Auth::user();
        $result = $integrationService->initialize($user);

        return response()->json(['success' => $result], $result ? 200 : 500);
    }

    public function syncYouTube()
    {
        $user = Auth::user();
        $lock = \Illuminate\Support\Facades\Cache::lock('youtube_import_'.$user->id, 30);

        if (! $lock->get()) {
            return response()->json(['success' => true, 'message' => 'Import already running']);
        }

        try {
            $integration = \App\Models\Integration::where('user_id', $user->id)
                ->where('provider', 'youtube')
                ->first();

            if ($integration && in_array($integration->phase, [\App\Models\Integration::PHASE_CONNECTING, \App\Models\Integration::PHASE_EXTRACTING, \App\Models\Integration::PHASE_PROCESSING])) {
                return response()->json(['success' => true, 'message' => 'Import already in progress']);
            }

            if ($integration && $integration->phase === \App\Models\Integration::PHASE_PENDING) {
                try {
                    $integration->transitionTo(\App\Models\Integration::PHASE_CONNECTING, 'Dispatching YouTube import...');
                } catch (\App\Exceptions\InvalidIntegrationTransitionException $e) {
                    \Illuminate\Support\Facades\Log::warning('Phase transition skipped: '.$e->getMessage());
                }
            }

            \App\Jobs\ProcessYouTubeImport::dispatch($user->id)->onQueue(config('integrations.youtube.initialization.queue', 'high'));

            return response()->json(['success' => true]);
        } finally {
            $lock->release();
        }
    }

    public function pause(Request $request, $provider)
    {
        abort_unless(in_array($provider, ['gmail', 'youtube', 'rss']), 422, 'Invalid provider');

        $request->validate([
            'mode' => 'nullable|in:pause,remove',
        ]);

        $mode = $request->input('mode', 'pause');
        if ($provider !== 'youtube') {
            $mode = 'pause';
        }

        $integration = \App\Models\Integration::where('user_id', Auth::id())
            ->where('provider', $provider)
            ->first();

        // Channels can also be removed later, while the integration is already paused.
        $alreadyPaused = $integration?->phase === \App\Models\Integration::PHASE_PAUSED;

        if ($integration && ! $alreadyPaused) {
            try {
                $integration->transitionTo(\App\Models\Integration::PHASE_PAUSED);
            } catch (\App\Exceptions\InvalidIntegrationTransitionException $e) {
                \Illuminate\Support\Facades\Log::warning('Phase transition skipped: '.$e->getMessage());
            }
        }

        if ($mode === 'remove') {
            \App\Jobs\RemoveYouTubeSources::dispatch(Auth::id());

            app(\App\Services\NotificationService::class)->notify(
                userId: Auth::id(),
                type: 'integration.'.$provider.'.paused',
                message: $alreadyPaused ? 'Removing YouTube channels' : 'YouTube paused',
                meta: ['description' => 'Your YouTube channels and their videos are being removed.'],
                dedupKey: $provider.'_auth_disconnect',
                displayMode: 'notice',
                isDismissible: true
            );
        } else {
            app(\App\Services\NotificationService::class)->notify(
                userId: Auth::id(),
                type: 'integration.'.$provider.'.paused',
                message: ucfirst($provider).($provider === 'youtube' ? ' paused' : ' Disconnected'),
                meta: ['description' => "Your $provider integration has been paused."],
                dedupKey: $provider.'_auth_disconnect',
                displayMode: 'notice',
                isDismissible: true
            );
        }

        return redirect()->back()->with('success', __(ucfirst($provider).' disconnected successfully.'));
    }

    /**
     * Resume a paused YouTube integration without a new OAuth round-trip.
     * Pause never touches the Google token, so the import page can run again
     * with the token we hold. The import is idempotent, so channels kept on
     * pause are not duplicated and channels removed on pause come back.
     */
    public function resume(Request $request, string $provider)
    {
        abort_unless($provider === 'youtube', 422, 'Invalid provider');

        $integration = \App\Models\Integration::where('user_id', Auth::id())
            ->where('provider', $provider)
            ->first();

        if (! $integration || $integration->phase !== \App\Models\Integration::PHASE_PAUSED) {
            return redirect()->back();
        }

        $integration->transitionTo(\App\Models\Integration::PHASE_PENDING, 'Waiting for subscription import...');

        return redirect()->route('integrations.youtube');
    }

    public function logError(Request $request)
    {
        $request->validate([
            'message' => 'required|string|max:255',
            'provider' => 'nullable|in:gmail,youtube,rss',
        ]);

        $provider = $request->input('provider', 'Account');
        $errorMsg = $request->input('message');

        \Illuminate\Support\Facades\Log::warning('[IntegrationController] Client-side error reported', ['user' => Auth::id(), 'provider' => $provider, 'msg' => $errorMsg]);

        $title = "Failed to synchronize {$provider}";
        $description = $errorMsg;

        if (str_contains(strtolower($errorMsg), 'too many attempts')) {
            $title = 'Rate Limit Reached';
            $description = "Please wait a moment before trying to sync your {$provider} again.";
        }

        app(\App\Services\NotificationService::class)->notify(
            userId: Auth::id(),
            type: 'integration.sync.error',
            message: $title,
            meta: ['description' => $description],
            dedupKey: 'integration_sync_error_'.Auth::id(),
            displayMode: 'notice',
            isDismissible: true
        );

        return response()->json(['success' => true]);
    }
}
