<?php

namespace App\Jobs;

use App\Domain\Updates\SpotlightEngine;
use App\Models\User;
use App\Services\NotificationService;
use App\Services\Pulse\PulseEngine;
use App\Services\SourceService;
use App\Services\SubjectCleanupService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/**
 * Cleans a user's existing update subjects after they turn on "Clean subjects"
 * (new updates are cleaned at ingestion). Idempotent: a retry only touches what is left.
 */
class CleanExistingSubjectsJob implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 2;

    /**
     * Below the Redis connection's retry_after (90 s), so a slow run is never picked up twice.
     */
    public int $timeout = 80;

    public function __construct(public int $userId)
    {
        $this->onQueue('default');
    }

    public function uniqueId(): string
    {
        return "clean_subjects_user_{$this->userId}";
    }

    public function handle(
        SubjectCleanupService $cleanupService,
        NotificationService $notificationService,
        SourceService $sourceService,
        PulseEngine $pulseEngine,
    ): void {
        $user = User::find($this->userId);

        // Turned off again before the job ran — respect the latest choice.
        if (! $user || ! ($user->preferences['clean_subjects'] ?? false)) {
            return;
        }

        $result = $cleanupService->cleanExistingForUser($user->id);

        if ($result['changed'] > 0) {
            $sourceService->clearUserSourcesCache($user->id);
            SpotlightEngine::clearCache($user->id);
            $pulseEngine->forget($user);
        }

        $notificationService->notify(
            userId: $user->id,
            type: 'update.clean_subjects.completed',
            message: 'Update titles cleaned',
            meta: ['changed' => $result['changed']],
            dedupKey: "update.clean_subjects.{$user->id}",
            displayMode: 'toast',
        );
    }

    /**
     * Close the "started" toast's lifecycle instead of leaving it pending.
     */
    public function failed(?\Throwable $exception): void
    {
        app(NotificationService::class)->notify(
            userId: $this->userId,
            type: 'update.clean_subjects.failed',
            message: 'Could not clean update titles',
            dedupKey: "update.clean_subjects.{$this->userId}",
            displayMode: 'toast',
        );
    }
}
