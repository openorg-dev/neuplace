<?php

namespace App\Jobs;

use App\Events\Cache\UpdatesIngested;
use App\Events\GmailInitialProcessUpdated;
use App\Exceptions\InvalidIntegrationTransitionException;
use App\Mail\Integrations\GmailSyncFailedMail;
use App\Models\ExtractedEmail;
use App\Models\Integration;
use App\Models\User;
use App\Models\UserSourceSetting;
use App\Services\NotificationService;
use App\Services\SourceService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

class FinalizeOnboardingJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    private int $maxReschedules = 20;

    public int $attempt = 0;

    public int $userId;

    public function __construct(int $userId, int $attempt = 0)
    {
        $this->userId = $userId;
        $this->attempt = $attempt;
    }

    public function handle(): void
    {
        if ($this->attempt >= $this->maxReschedules) {
            Log::error("FinalizeOnboardingJob: Max reschedules reached for user {$this->userId}. Forcing done.");
            $integration = Integration::where('user_id', $this->userId)->where('provider', 'gmail')->first();
            if ($integration) {
                try {
                    $integration->transitionTo('done', 'Integration forcefully done after timeout.');
                } catch (InvalidIntegrationTransitionException $e) {
                    Log::warning('Phase transition skipped: '.$e->getMessage());
                }
            }

            return;
        }

        $lockKey = "finalize-lock-user-{$this->userId}";

        try {
            // Only one job may hold the lock; wait up to 5 seconds, otherwise bail out
            Cache::lock($lockKey, 30)->block(5, function () {

                broadcast(new GmailInitialProcessUpdated($this->userId, 'finalizing', 'Finalizing initialization...'));
                Log::info('Gmail Phase [finalizing]: Finalizing initialization...');
                Log::info('Broadcast successful for phase: finalizing');

                if (Cache::has("finalize_broadcasted_user_{$this->userId}")) {
                    Log::info("✅ Finalize already detected in cache for user: {$this->userId}");

                    return;
                }

                $pending = ExtractedEmail::where('user_id', $this->userId)
                    ->where('source_type', 'email')
                    ->whereIn('status', ['initializing', 'pending', 'processing'])
                    ->exists();

                if ($pending) {
                    $stuckEmails = ExtractedEmail::where('user_id', $this->userId)
                        ->where('source_type', 'email')
                        ->whereIn('status', ['initializing', 'pending', 'processing'])
                        ->limit(5)
                        ->get(['id', 'status', 'message_id']);

                    $details = $stuckEmails->map(fn ($e) => "#{$e->id}({$e->status})")->implode(', ');
                    Log::info("🕐 Initialization still in progress for user: {$this->userId}. Stuck emails: {$details}");

                    FinalizeOnboardingJob::dispatch($this->userId, $this->attempt + 1)
                        ->delay(now()->addSeconds(12))
                        ->onQueue(config('integrations.gmail.initialization.queue', 'high'));

                    return;
                }

                // First and only broadcast, guarded by the lock
                Cache::put("finalize_broadcasted_user_{$this->userId}", true, now()->addMinutes(10));

                $integration = Integration::where('user_id', $this->userId)->where('provider', 'gmail')->first();
                if ($integration) {
                    try {
                        $integration->transitionTo('done', 'Integration done.');
                    } catch (InvalidIntegrationTransitionException $e) {
                        Log::warning('Phase transition skipped: '.$e->getMessage());
                    }
                }

                $user = User::find($this->userId);

                if ($user) {
                    $user->update(['last_synced_at' => now()->timezone('UTC')]);
                }

                $notificationService = app(NotificationService::class);

                // Clear cache so post-onboarding reads see fresh data
                app(SourceService::class)->clearUserSourcesCache($this->userId);
                UpdatesIngested::dispatch($this->userId);

                // 1. Connection success notice (now dispatched by the controller)
                // $notificationService->notify(
                //   userId: $this->userId,
                //   type: 'initialization.completed',
                //   message: 'Google account successfully connected',
                //   dedupKey: "onboarding.success.{$this->userId}"
                // );

                $sourceCount = UserSourceSetting::where('user_id', $this->userId)
                    ->whereHas('source', function ($query) {
                        $query->where('source_type', 'email');
                    })
                    ->count();
                $emailCount = ExtractedEmail::where('user_id', $this->userId)
                    ->where('source_type', 'email')
                    ->count();

                $notificationService->notify(
                    userId: $this->userId,
                    type: 'initialization.completed',
                    message: 'Gmail Setup Completed',
                    meta: [
                        'description' => "Your library now contains {$emailCount} emails across {$sourceCount} sources ready in your feed.",
                    ],
                    dedupKey: "onboarding.success.{$this->userId}",
                    displayMode: 'notice',
                    isDismissible: true
                );

                // Dispatch onboarding completion email removed to reduce email fatigue.

                broadcast(new GmailInitialProcessUpdated($this->userId, 'done', 'Initialization done.'));
                Log::info('Broadcast successful for phase: done');
                Log::info("✅ Initialization finalized for user: {$this->userId}");
            });
        } catch (LockTimeoutException $e) {
            Log::info("FinalizeOnboardingJob: Lock not acquired for user {$this->userId}, another instance running.");

            return;
        }
    }

    public function failed(\Throwable $exception): void
    {
        Log::error("❌ FinalizeOnboardingJob failed for user {$this->userId}: ".$exception->getMessage());

        $integration = Integration::where('user_id', $this->userId)->where('provider', 'gmail')->first();
        if ($integration) {
            try {
                $integration->transitionTo('failed', 'Failed to finalize initialization.');
            } catch (InvalidIntegrationTransitionException $e) {
                Log::warning('Phase transition skipped: '.$e->getMessage());
            }
        }

        $user = User::find($this->userId);
        if ($user) {
            Mail::to($user)->queue(
                new GmailSyncFailedMail($user, $exception->getMessage())
            );
        }

        broadcast(new GmailInitialProcessUpdated($this->userId, 'failed', 'Initialization failed.'));
    }
}
