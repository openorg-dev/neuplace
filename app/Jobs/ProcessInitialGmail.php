<?php

namespace App\Jobs;

use App\Events\GmailInitializationFailed;
use App\Events\GmailInitialProcessUpdated;
use App\Exceptions\GoogleReconnectRequiredException;
use App\Exceptions\InvalidIntegrationTransitionException;
use App\Models\Integration;
use App\Models\User;
use App\Services\EmailExtractionService;
use App\Services\EntitlementService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

class ProcessInitialGmail implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $userId;

    // Nullable with lazy init to avoid queue serialization issues
    // protected ?EmailExtractionService $extractionService = null;

    public $tries = 3;

    public $timeout = 600; // 10 minutes

    public $retryAfter = 660; // Wait 11 minutes before retrying to prevent overlapping execution

    public function uniqueId()
    {
        return 'initial_gmail_'.$this->userId;
    }

    public function uniqueFor()
    {
        return 600;
    }

    public function __construct(int $userId)
    {
        $this->userId = $userId;
    }

    public function handle(EmailExtractionService $emailExtractionService)
    {
        Cache::forget("finalize_broadcasted_user_{$this->userId}");

        $user = User::find($this->userId);

        if (! $user) {
            return;
        }

        $updatePhase = function (string $phase, string $message) use ($user) {
            $integration = Integration::firstOrCreate(
                ['user_id' => $user->id, 'provider' => 'gmail'],
                ['phase' => Integration::PHASE_PENDING]
            );

            if ($integration->wasRecentlyCreated) {
                $integration->initializePhase($phase, $message);
            } else {
                try {
                    $integration->transitionTo($phase, $message);
                } catch (InvalidIntegrationTransitionException $e) {
                    // Log invalid state transitions without failing the job
                    Log::warning('Phase transition skipped: '.$e->getMessage());
                }
            }

            Log::info("Gmail Phase [{$phase}]: {$message}");
            try {
                broadcast(new GmailInitialProcessUpdated($user->id, $phase, $message));
                Log::info("Broadcast successful for phase: {$phase}");
            } catch (\Exception $e) {
                Log::error("Broadcast failed for phase [{$phase}]: ".$e->getMessage());
            }
        };

        if (! app(EntitlementService::class)->canSync($user)) {
            Log::info("⏸️ Initial Sync paused for user {$this->userId} due to expired subscription.");
            $updatePhase('error', 'Subscription required to sync emails.');

            return;
        }

        $updatePhase('connecting', 'Connecting to your mailbox...');

        try {
            $client = $emailExtractionService->getClientForUser($this->userId);
        } catch (GoogleReconnectRequiredException $e) {
            $updatePhase('error', 'Google account reconnection required.');
            $this->fail($e);

            return;
        }

        if (! $client) {
            $updatePhase('error', 'Failed to connect to Gmail.');

            return;
        }

        $updatePhase('extracting', 'Extracting your emails...');

        // $start = now()->subDays(7)->startOfDay()->setTimezone('UTC');
        // $end   = now()->endOfDay()->setTimezone('UTC');

        $windowDays = config('integrations.gmail.initialization.active_window_days', 1);

        // Convert lookback window from the user's timezone to UTC
        $localNow = now($user->timezone);
        $start = $localNow->copy()->subDays($windowDays)->timezone('UTC');
        $end = $localNow->copy()->timezone('UTC');

        $result = $emailExtractionService->extractEmailsForUser($this->userId, $start, $end, 'onboarding');

        if (! $result['success'] || $result['processed'] === 0) {
            Log::error("Gmail extraction failed or empty for user {$this->userId}", $result);
            $updatePhase('failed', 'Failed to extract emails. Please try again or check if you have any recent emails.');

            return;
        }
        // 3. Processing
        $updatePhase('processing', 'Processing your emails...');

        Log::info('Dispatching FinalizeOnboardingJob. Broadcaster: '.config('broadcasting.default'));

        // 4. Finalize
        FinalizeOnboardingJob::dispatch($this->userId)->onQueue(config('integrations.gmail.initialization.queue', 'high'));
    }

    // public function handle()
    // {
    //   // Lazy initialization
    //   $this->extractionService = $this->extractionService ?? app(EmailExtractionService::class);

    //   Log::debug('Gmail initialization started for user: ' . $this->user->id);
    //   Cache::forget("finalize_broadcasted_user_{$this->user->id}");

    //   $this->updatePhase('connecting', 'Connecting to your mailbox...');

    //   $client = $this->extractionService->getClientForUser($this->user->id);

    //   if (!$client) {
    //     throw new \Exception("Gmail connection failed.");
    //   }

    //   $this->updatePhase('extracting', 'Extracting your e-mails...');

    //   $start = now($this->user->timezone)->subDays(7)->endOfDay()->setTimezone('UTC');
    //   $end   = now($this->user->timezone)->addDay()->endOfDay()->setTimezone('UTC');

    //   $extractedEmails = $this->extractionService->extractEmails($this->user, $client,  $start, $end);

    //   $this->updatePhase('processing', 'Processing your e-mails...');

    //   foreach ($extractedEmails as $mail) {
    //     try {

    //       //
    //       $sanitizedName = SourceHelper::sanitizeName($mail['sender_name']);

    //       if (empty($sanitizedName)) {
    //         continue;
    //       }

    //       // 2. Source record (unique)
    //       $source = \App\Models\Source::firstOrCreate(
    //         ['source_name' => $sanitizedName]
    //       );

    //       // 3. User-source relation
    //       \App\Models\UserSourceSetting::firstOrCreate(
    //         [
    //           'user_id'   => $this->user->id,
    //           'source_id' => $source->id
    //         ],
    //         ['status' => 'active'] // default status
    //       );

    //       // 4. ExtractedEmail record
    //       $email = \App\Models\ExtractedEmail::firstOrCreate(
    //         ['message_id' => $mail['message_id']],
    //         [
    //           'status'       => 'pending',
    //           'user_id'      => $this->user->id,
    //           'source_id'    => $source->id,
    //           'sender_name'  => $sanitizedName,
    //           'sender_email' => EmailHelper::sanitize($mail['sender_email'] ?? $mail['from'] ?? null),
    //           'sent_at'      => $mail['sent_at'] ?? now(),
    //           'subject'      => $mail['subject'] ?? '(No Subject)',
    //           'body'         => $mail['body'] ?? null,
    //         ]
    //       );

    //       // 5. Dispatch job for new email
    //       if ($email->wasRecentlyCreated) {
    //         \App\Jobs\ProcessMailJob::dispatch($email->id, $this->user->id, 'onboarding')->onQueue('high');
    //       }
    //     } catch (\Exception $e) {
    //       Log::warning("Failed to save/dispatch mail: " . $e->getMessage());
    //     }
    //   }

    //   \App\Jobs\FinalizeOnboardingJob::dispatch($this->user->id)->onQueue('high');
    // }

    // private function updatePhase(string $phase, string $message)
    // {
    //   \App\Models\Initialization::where('user_id', $this->user->id)->update([
    //     'phase'   => $phase,
    //     'message' => $message
    //   ]);

    //   broadcast(new GmailInitialProcessUpdated($this->user->id, $phase, $message));
    //   Log::debug("Phase updated to {$phase} for user: " . $this->user->id);
    // }

    public function failed(\Throwable $exception)
    {
        Log::error("❌ ProcessInitialGmail Job Failed for user {$this->userId}: ".$exception->getMessage(), [
            'trace' => $exception->getTraceAsString(),
        ]);

        $retryCount = $this->attempts();

        $userFriendlyMessage = $exception->getMessage();
        if ($retryCount < $this->tries) {
            $userFriendlyMessage .= " Retrying ({$retryCount}/{$this->tries})...";
        } else {
            $userFriendlyMessage = 'We couldn’t complete the Gmail sync. Please try again later or contact support.';
        }

        $integration = Integration::where('user_id', $this->userId)
            ->where('provider', 'gmail')
            ->first();

        if ($integration) {
            try {
                $integration->transitionTo('failed', $userFriendlyMessage);
            } catch (InvalidIntegrationTransitionException $e) {
                Log::warning('Phase transition skipped: '.$e->getMessage());
            }
        }

        event(new GmailInitializationFailed($this->userId, $userFriendlyMessage));
    }
}
