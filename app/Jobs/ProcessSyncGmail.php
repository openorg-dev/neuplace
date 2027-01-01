<?php

namespace App\Jobs;

use App\Events\Cache\UpdatesIngested;
use App\Events\SyncGmailCompleted;
use App\Exceptions\GoogleReconnectRequiredException;
use App\Exceptions\InvalidIntegrationTransitionException;
use App\Models\Integration;
use App\Models\User;
use App\Services\CircuitBreakerService;
use App\Services\EmailExtractionService;
use App\Services\EntitlementService;
use App\Services\NotificationService;
use App\Services\SyncOnStartService;
use Carbon\Carbon;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

class ProcessSyncGmail implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public int $timeout = 300;

    public int $retryAfter = 360;

    public function uniqueId()
    {
        return 'sync_gmail_'.$this->userId;
    }

    public function uniqueFor()
    {
        return 300;
    }

    public int $userId;

    public function __construct(int $userId)
    {
        $this->userId = $userId;
    }

    public function handle(EmailExtractionService $extractionService): void
    {
        $broadcasted = false;

        try {
            Log::debug("▶️ ProcessSyncGmail handle started for user {$this->userId}");

            $breaker = new CircuitBreakerService('gmail-api');

            if ($breaker->isOpen()) {
                Log::info("[CircuitBreaker] 'gmail-api' OPEN — releasing job.", [
                    'user_id' => $this->userId,
                ]);
                $this->release(CircuitBreakerService::OPEN_TTL_SECONDS);

                return;
            }

            $user = User::find($this->userId);

            if (! $user) {
                Log::warning("❌ User not found (ID: {$this->userId})");

                return;
            }

            if (! app(EntitlementService::class)->canSync($user)) {
                Log::info("⏸️ Sync paused for user {$this->userId} due to expired subscription.");

                return;
            }

            $gmailIntegration = Integration::where('user_id', $this->userId)
                ->where('provider', 'gmail')
                ->first();

            if (! $gmailIntegration || in_array($gmailIntegration->phase, [Integration::PHASE_PAUSED, Integration::PHASE_REVOKED])) {
                Log::info('⏸️ Sync skipped: Gmail integration is not active (Status: '.($gmailIntegration->phase ?? 'missing').") for user {$this->userId}");

                return;
            }
            // Convert window from the user's timezone to UTC
            $localNow = now($user->timezone);

            $start = $user->last_synced_at
              ? Carbon::parse($user->last_synced_at, 'UTC')->setTimezone($user->timezone)
              : $localNow->copy()->subDay()->startOfDay();

            $end = $localNow;
            // $start = $user->last_synced_at ?? now()->subDays(1)->startOfDay();
            // $end   = now();

            try {

                $result = $extractionService->extractEmailsForUser(
                    $user->id,
                    $start->copy()->timezone('UTC'),
                    $end->copy()->timezone('UTC'),
                    context: 'sync'
                );

                // Persist last sync timestamp in UTC
                $user->update(['last_synced_at' => $end->copy()->timezone('UTC')]);

                // Reset consecutive failure counter
                $breaker->recordSuccess();

                if (($result['processed'] ?? 0) > 0) {
                    UpdatesIngested::dispatch($user->id, $result['affected_sources'] ?? []);
                }

                // Clear first: the page reloads its notices on this event and must not find the sync still active.
                app(SyncOnStartService::class)->clearActive($this->userId);

                event(new SyncGmailCompleted(
                    userId: $user->id,
                    stats: [
                        'new_updates' => $result['processed'],
                    ],
                    affectedSourceIds: $result['affected_sources']
                ));
                $broadcasted = true;

                Log::info('✅ [Sync] emails extracted', [
                    'user_id' => $user->id,
                    'stats' => $result['processed'],
                    'affected sources' => $result['affected_sources'],
                ]);

            } catch (GoogleReconnectRequiredException $e) {
                Log::warning("⚠️ [Sync] Google reconnection required for user {$user->id}");
                $this->fail($e);

                return;
            } catch (\Throwable $e) {
                Log::error('❌ [Sync] Extraction failed', [
                    'user_id' => $user->id,
                    'error' => $e->getMessage(),
                ]);

                // Increment circuit breaker counter on Gmail API error
                $wasOpen = $breaker->isOpen();
                $breaker->recordFailure();
                if (! $wasOpen && $breaker->isOpen()) {
                    Log::critical('[CircuitBreaker] Gmail API circuit opened!', [
                        'user_id' => $this->userId,
                    ]);
                }

                return;
            }
        } finally {
            $wasSyncOnStartActive = app(SyncOnStartService::class)->clearActive($this->userId);

            if ($wasSyncOnStartActive && ! $broadcasted) {
                event(new SyncGmailCompleted(
                    userId: $this->userId,
                    stats: ['new_updates' => 0],
                    affectedSourceIds: []
                ));
            }
        }
    }

    public function failed(\Throwable $exception): void
    {
        Log::error("❌ ProcessSyncGmail permanently failed for user {$this->userId}", [
            'error' => $exception->getMessage(),
        ]);

        $integration = Integration::where('user_id', $this->userId)
            ->where('provider', 'gmail')
            ->first();
        if ($integration) {
            try {
                $userFriendlyMessage = 'We couldn’t sync your emails. Please try again later or reconnect your account.';
                $integration->transitionTo(Integration::PHASE_FAILED, $userFriendlyMessage);
            } catch (InvalidIntegrationTransitionException $e) {
                Log::warning('Phase transition skipped: '.$e->getMessage());
            }
        }

        app(NotificationService::class)->notify(
            userId: $this->userId,
            type: 'integration.gmail.sync.failed',
            message: 'Gmail Sync Failed',
            meta: ['description' => 'We could not sync your emails. Please check your connection or try reconnecting.'],
            dedupKey: 'gmail_sync_failed_'.$this->userId,
            displayMode: 'alert',
            isDismissible: true
        );

        if (app(SyncOnStartService::class)->clearActive($this->userId)) {
            event(new SyncGmailCompleted(
                userId: $this->userId,
                stats: ['new_updates' => 0],
                affectedSourceIds: []
            ));
        }
    }
}
