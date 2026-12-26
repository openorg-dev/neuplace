<?php

namespace App\Services;

use App\Contracts\IntegrationServiceInterface;
use App\Events\GmailInitializationFailed;
use App\Events\GmailInitialProcessUpdated;
use App\Jobs\ProcessInitialGmail;
use App\Jobs\ProcessSyncGmail;
use App\Models\Integration;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

class DefaultIntegrationService implements IntegrationServiceInterface
{
    public function initialize(User $user): bool
    {
        try {
            $lock = Cache::lock('integration_start_'.$user->id, 30);

            if (! $lock->get()) {
                Log::warning("Integration race condition prevented for user {$user->id}");

                return true; // Already running logic elsewhere
            }

            try {
                // Check latest status
                $gmailIntegration = Integration::where('user_id', $user->id)
                    ->where('provider', 'gmail')
                    ->first();

                if ($gmailIntegration && in_array($gmailIntegration->phase, ['connecting', 'extracting', 'processing', 'finalizing', 'done'])) {
                    Log::info("Integration skipped - already in progress or completed ({$gmailIntegration->phase}) for user {$user->id}");

                    // Broadcast the current state so the UI can resume from where it left off
                    broadcast(new GmailInitialProcessUpdated($user->id, $gmailIntegration->phase, $gmailIntegration->message));

                    return true;
                }

                ProcessInitialGmail::dispatch($user->id)->onQueue(config('integrations.gmail.initialization.queue', 'high'));

                return true;
            } finally {
                $lock->release();
            }
        } catch (\Throwable $e) {
            Log::error("DefaultIntegrationService failed: {$e->getMessage()}");

            event(new GmailInitializationFailed(
                $user->id,
                'Sorry initialization failed!'
            ));

            // broadcast(new GmailInitialProcessUpdated($user->id, 'failed', 'Initialization failed'));
            return false;
        }
    }

    public function sync(): bool
    {
        $dispatched = 0;
        $success = true;

        User::whereHas('googleToken', function ($query) {
            $query->where('valid', true)->where('reconnect_required', false);
        })->chunkById(100, function ($users) use (&$dispatched, &$success) {
            foreach ($users as $user) {
                try {
                    $delay = intdiv($dispatched, 20) * 15;
                    ProcessSyncGmail::dispatch($user->id)
                        ->onQueue(config('integrations.gmail.sync.queue', 'gmail-sync'))
                        ->delay(now()->addSeconds($delay));
                    $dispatched++;
                    Log::info("🔁 ProcessSyncGmail: Dispatched for user {$user->id}");
                } catch (\Throwable $e) {
                    Log::error("❌ ProcessSyncGmail: Failed for user {$user->id}: {$e->getMessage()}");
                    $success = false;
                }
            }
        });

        Log::info("✅ ProcessSyncGmail finished. Dispatched for {$dispatched} users.");

        return $success;
    }
}
