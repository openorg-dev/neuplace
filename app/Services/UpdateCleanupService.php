<?php

namespace App\Services;

use App\Models\Reminder;
use Illuminate\Support\Facades\Log;

class UpdateCleanupService
{
    public function __construct(
        private ReminderService $reminderService
    ) {}

    /**
     * Clean up all related records when an email is deleted.
     */
    public function cleanupEmailRelations(int $emailId): array
    {
        $result = [
            'recently_reads_deleted' => 0,
            'reminders_deleted' => 0,
            'cache_cleared_for_users' => [],
        ];

        try {
            // 1. Fetch affected user_ids before deleting reminders
            $userIds = Reminder::where('email_id', $emailId)
                ->distinct()
                ->pluck('user_id');

            $result['reminders_deleted'] = Reminder::where('email_id', $emailId)->delete();

            // 3. Clear caches
            foreach ($userIds as $userId) {
                $this->reminderService->clearUserRemindersCache($userId);
                $result['cache_cleared_for_users'][] = $userId;
            }

            Log::info('Email relations cleanup completed', [
                'email_id' => $emailId,
                'result' => $result,
            ]);

            return $result;
        } catch (\Exception $e) {
            Log::error('Email relations cleanup failed', [
                'email_id' => $emailId,
                'error' => $e->getMessage(),
            ]);

            return $result;
        }
    }
}
