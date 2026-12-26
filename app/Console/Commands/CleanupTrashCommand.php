<?php

namespace App\Console\Commands;

use App\Events\Cache\UpdatesDeleted;
use App\Models\ExtractedEmail;
use App\Services\NotificationService;
use Illuminate\Console\Command;

class CleanupTrashCommand extends Command
{
    protected $signature = 'trash:cleanup';

    protected $description = 'Permanently delete items in trash older than retention period';

    public function handle(): int
    {
        $userDeletedCounts = [];

        ExtractedEmail::onlyTrashed()
            ->with('user')
            ->chunkById(100, function ($emails) use (&$userDeletedCounts) {
                foreach ($emails as $email) {
                    $user = $email->user;
                    if (! $user) {
                        continue;
                    }

                    $settings = $user->getRetentionSettings();
                    $keepDays = (int) ($settings['trash_keep'] ?? 0);

                    if ($keepDays > 0 && $email->deleted_at->addDays($keepDays)->isPast()) {
                        $email->forceDelete();
                        $userDeletedCounts[$user->id] = ($userDeletedCounts[$user->id] ?? 0) + 1;
                    }
                }
            });

        foreach ($userDeletedCounts as $userId => $count) {
            if ($count > 0) {
                UpdatesDeleted::dispatch((int) $userId);

                app(NotificationService::class)->notify(
                    userId: $userId,
                    type: 'system_health.cleanup.completed',
                    message: "Trash Cleanup: {$count} items permanently removed.",
                    displayMode: 'notice',
                    meta: ['count' => $count],
                    dedupKey: "trash.cleanup.{$userId}"
                );
            }
        }

        $this->info('Trash cleanup completed.');

        return self::SUCCESS;
    }
}
