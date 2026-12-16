<?php

namespace App\Services;

use App\Jobs\ProcessSyncGmail;
use App\Jobs\SyncRssSourcesDispatchJob;
use App\Models\Integration;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

class SyncOnStartService
{
    public const RSS_LAST_DISPATCH_KEY = 'rss:last_dispatch_at';

    public static function lockKey(int $userId): string
    {
        return "sync_on_start:lock:{$userId}";
    }

    public static function cooldownKey(int $userId): string
    {
        return "sync_on_start:cooldown:{$userId}";
    }

    public static function activeKey(int $userId): string
    {
        return "sync_on_start:active:{$userId}";
    }

    public function isActive(int $userId): bool
    {
        return Cache::has(self::activeKey($userId));
    }

    public function clearActive(int $userId): bool
    {
        return (bool) Cache::pull(self::activeKey($userId), false);
    }

    public function triggerForUser(User $user): bool
    {
        $dispatchedGmail = $this->dispatchGmailIfStale($user);
        $this->dispatchRssIfStale();

        return $dispatchedGmail;
    }

    public function triggerAllStale(): int
    {
        $dispatched = 0;

        User::whereHas('googleToken', function ($query) {
            $query->where('valid', true)->where('reconnect_required', false);
        })->whereIn('id', Integration::query()
            ->select('user_id')
            ->where('provider', 'gmail')
            ->where('phase', Integration::PHASE_DONE)
        )->chunkById(100, function ($users) use (&$dispatched) {
            foreach ($users as $user) {
                if ($this->dispatchGmailIfStale($user)) {
                    $dispatched++;
                }
            }
        });

        $this->dispatchRssIfStale();

        return $dispatched;
    }

    public function dispatchGmailIfStale(User $user): bool
    {
        if (Cache::has(self::cooldownKey($user->id)) || Cache::has(self::activeKey($user->id))) {
            return false;
        }

        $lock = Cache::lock(self::lockKey($user->id), 15);

        if (! $lock->get()) {
            return false;
        }

        try {
            if (Cache::has(self::cooldownKey($user->id)) || Cache::has(self::activeKey($user->id))) {
                return false;
            }

            if (! $this->isUserGmailStaleAndEligible($user)) {
                return false;
            }

            Cache::put(self::activeKey($user->id), true, now()->addMinutes(5));
            Cache::put(self::cooldownKey($user->id), true, now()->addMinutes(15));

            ProcessSyncGmail::dispatch($user->id)
                ->onQueue(config('integrations.gmail.sync.queue', 'gmail-sync'));

            Log::info("[SyncOnStart] Dispatched ProcessSyncGmail for stale user {$user->id}.");

            return true;
        } finally {
            $lock->release();
        }
    }

    public function dispatchRssIfStale(): bool
    {
        $thresholdHours = (int) config('integrations.sync.stale_after_hours', 6);

        if (! $this->isRssStale($thresholdHours)) {
            return false;
        }

        $lock = Cache::lock('sync_on_start:rss:lock', 15);

        if (! $lock->get()) {
            return false;
        }

        try {
            if (! $this->isRssStale($thresholdHours)) {
                return false;
            }

            Cache::put(self::RSS_LAST_DISPATCH_KEY, now()->toIso8601String(), now()->addDays(30));

            SyncRssSourcesDispatchJob::dispatch(includeInactive: true)
                ->onQueue(config('integrations.rss.sync.queue', 'rss-sync'));

            Log::info('[SyncOnStart] Dispatched SyncRssSourcesDispatchJob (includeInactive: true).');

            return true;
        } finally {
            $lock->release();
        }
    }

    protected function isUserGmailStaleAndEligible(User $user): bool
    {
        $thresholdHours = (int) config('integrations.sync.stale_after_hours', 6);

        if ($user->last_synced_at !== null && ! $user->last_synced_at->lt(now()->subHours($thresholdHours))) {
            return false;
        }

        $token = $user->googleToken;
        if (! $token || ! $token->valid || $token->reconnect_required) {
            return false;
        }

        return Integration::where('user_id', $user->id)
            ->where('provider', 'gmail')
            ->where('phase', Integration::PHASE_DONE)
            ->exists();
    }

    protected function isRssStale(int $thresholdHours): bool
    {
        $lastDispatch = Cache::get(self::RSS_LAST_DISPATCH_KEY);

        if ($lastDispatch === null) {
            return true;
        }

        $timestamp = is_numeric($lastDispatch)
            ? Carbon::createFromTimestamp((int) $lastDispatch)
            : Carbon::parse($lastDispatch);

        return $timestamp->lt(now()->subHours($thresholdHours));
    }
}
