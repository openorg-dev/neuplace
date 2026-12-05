<?php

namespace App\Services;

use App\Cache\ReminderPagesCache;
use App\Models\Reminder;
use App\Services\Search\ReminderSearchService;
use App\Traits\LogsExceptions;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;

class ReminderService
{
    use LogsExceptions;

    public function __construct(
        private ReminderSearchService $searchService
    ) {}

    /**
     * Get reminders matching search query.
     */
    public function searchReminders(
        int $userId,
        string $search,
        int $page = 1,
        int $perPage = 20
    ): LengthAwarePaginator {
        return $this->searchService->searchUserReminders(
            $userId,
            $search,
            $page,
            $perPage
        );
    }

    public function getReminders(int $userId, int $page = 1, int $perPage = 10): LengthAwarePaginator
    {
        $suffix = "page:{$page}:perpage:{$perPage}";

        return ReminderPagesCache::remember($userId, function () use ($userId, $page, $perPage) {
            return Reminder::with([
                'extractedEmail.source' => function ($query) use ($userId) {
                    $query->select(['id', 'source_name', 'primary_domain'])
                        ->with(['userSettings' => function ($q) use ($userId) {
                            $q->where('user_id', $userId)
                                ->whereNull('deleted_at')
                                ->select(['id', 'source_id', 'custom_name'])
                                ->limit(1);
                        }]);
                },
            ])
                ->where('user_id', $userId)
                ->orderByDesc('created_at', 'desc')
                ->paginate($perPage, ['*'], 'page', $page);
        }, $suffix);
    }

    /**
     * Get the user's active reminder count.
     */
    public function getActiveRemindersCount(int $userId): int
    {
        return Reminder::where('user_id', $userId)
            ->active()
            ->count();
    }

    /**
     * Create a new reminder.
     */
    public function createReminder(int $userId, int $emailId, $remindUntil = null)
    {

        try {
            return DB::transaction(function () use ($userId, $emailId, $remindUntil) {
                $reminder = Reminder::create([
                    'user_id' => $userId,
                    'email_id' => $emailId,
                    'remind_until' => $remindUntil ?? now()->addDays(7),
                ]);

                $this->clearUserRemindersCache($userId);

                return $reminder;
            });
        } catch (\Throwable $e) {
            // Log and re-throw for the component to catch
            $this->logException($e, 'reminder.create', [
                'user_id' => $userId,
                'email_id' => $emailId,
            ]);

            throw $e;
        }
    }

    /**
     * Delete a reminder (with policy check).
     */
    public function deleteReminder(int $userId, int $reminderId): bool
    {
        try {
            $reminder = Reminder::where('user_id', $userId)
                ->where('id', $reminderId)
                ->first();

            if (! $reminder) {
                throw new \Exception('Reminder not found');
            }

            return DB::transaction(function () use ($reminder, $userId) {
                $deleted = $reminder->delete();

                if ($deleted) {
                    $this->clearUserRemindersCache($userId);
                }

                return $deleted;
            });
        } catch (\Throwable $e) {
            $this->logException($e, 'reminder.delete', [
                'user_id' => $userId,
                'reminder_id' => $reminderId,
            ]);

            throw $e;
        }
    }

    /**
     * Delete a reminder by email ID (with policy check).
     */
    public function deleteReminderByEmail(int $userId, int $emailId): bool
    {
        try {
            $reminder = Reminder::where('user_id', $userId)
                ->where('email_id', $emailId)
                ->first();

            if (! $reminder) {
                Log::warning('Reminder not found for email', [
                    'user_id' => $userId,
                    'email_id' => $emailId,
                ]);

                return false;
            }

            if (! Gate::allows('delete', $reminder)) {
                Log::warning('User not authorized to delete reminder by email', [
                    'user_id' => $userId,
                    'email_id' => $emailId,
                    'reminder_user_id' => $reminder->user_id,
                ]);

                return false;
            }

            $deleted = $reminder->delete();

            if ($deleted) {
                $this->clearUserRemindersCache($userId);
                Log::info('Reminder deleted by email successfully', [
                    'user_id' => $userId,
                    'email_id' => $emailId,
                ]);
            }

            return $deleted;
        } catch (\Exception $e) {
            Log::error('Failed to delete reminder by email', [
                'user_id' => $userId,
                'email_id' => $emailId,
                'error' => $e->getMessage(),
            ]);

            return false;
        }
    }

    /**
     * Clear all reminder caches for the user.
     */
    public function clearUserRemindersCache(int $userId): void
    {
        ReminderPagesCache::invalidate($userId);
    }
}
