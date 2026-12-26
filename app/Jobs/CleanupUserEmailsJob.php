<?php

namespace App\Jobs;

use App\Events\Cache\UpdatesDeleted;
use App\Events\Cache\UpdatesRead;
use App\Models\User;
use App\Services\EntitlementService;
use App\Services\NotificationService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

class CleanupUserEmailsJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public function __construct(public User $user) {}

    public function handle(): void
    {
        try {
            $settings = $this->user->getRetentionSettings();
            $entitlementService = app(EntitlementService::class);

            Log::info("Garbage Collector: Cleanup started for User #{$this->user->id}");

            // 0. AUTO READ
            $autoReadCount = 0;
            if ($entitlementService->canUseAutoReadUpdates($this->user) && isset($settings['auto_read']) && $settings['auto_read'] > 0) {
                $autoReadCount = $this->user->extractedEmails()
                    ->isUnread()
                    ->where('created_at', '<', now()->subDays($settings['auto_read']))
                    ->update(['read_at' => now()]);
            }

            if ($autoReadCount > 0) {
                UpdatesRead::dispatch($this->user->id, 'auto');
            }

            // Apply Entitlement Limits to Retention Settings
            $updatesRetention = $entitlementService->retentionLimit($this->user, $settings['updates'] ?? 7);
            $readRetention = $entitlementService->retentionLimit($this->user, $settings['read'] ?? 7);

            // 1. GENEL UPDATES (0 = Never, skip)
            $updatesCount = 0;
            if ($updatesRetention > 0) {
                $updatesCount = $this->user->extractedEmails()
                    ->isGeneralUpdate()
                    ->where('created_at', '<', now()->subDays($updatesRetention))
                    ->delete();
            }

            // 2. RECENTLY READ (0 = Never, skip)
            $readCount = 0;
            if ($readRetention > 0) {
                $readCount = $this->user->extractedEmails()
                    ->isRead()
                    ->isNotSaved()
                    ->where('read_at', '<', now()->subDays($readRetention))
                    ->delete();
            }

            // 3. SAVED
            $savedCount = 0;
            if (isset($settings['saved']) && $settings['saved'] > 0) {
                $savedRetention = $entitlementService->retentionLimit($this->user, $settings['saved']);
                $savedCount = $this->user->extractedEmails()
                    ->isSaved()
                    ->where('saved_at', '<', now()->subDays($savedRetention))
                    ->delete();
            }

            $totalDeleted = $updatesCount + $readCount + $savedCount;

            if ($totalDeleted > 0) {
                UpdatesDeleted::dispatch($this->user->id);
            }

            if ($totalDeleted > 0 || $autoReadCount > 0) {
                $msgParts = [];
                if ($totalDeleted > 0) {
                    $msgParts[] = "{$totalDeleted} items removed";
                }
                if ($autoReadCount > 0) {
                    $msgParts[] = "{$autoReadCount} items marked as read";
                }
                $message = 'Cleanup completed: '.implode(' and ', $msgParts).' based on your retention settings.';

                app(NotificationService::class)->notify(
                    userId: $this->user->id,
                    type: 'system_health.cleanup.completed',
                    displayMode: 'notice',
                    message: $message,
                    dedupKey: "cleanup.success.{$this->user->id}"
                );
            }

            Log::info("Garbage Collector Success for User #{$this->user->id}: [AutoRead: $autoReadCount, Updates: $updatesCount, Read: $readCount, Saved: $savedCount]");
        } catch (\Throwable $e) {
            Log::error("Garbage Collector FAILED for User #{$this->user->id}: ".$e->getMessage(), [
                'user_id' => $this->user->id,
                'trace' => $e->getTraceAsString(),
            ]);

            // Re-throw to mark the job as failed for Laravel's retry handling
            $this->fail($e);
        }
    }
}
