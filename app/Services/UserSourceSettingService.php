<?php

namespace App\Services;

use App\Cache\FavoritesCache;
use App\Cache\WatchedSourcesCache;
use App\Events\Cache\SourceSettingsChanged;
use App\Models\Source;
use App\Models\UserSourceSetting;
use App\Traits\LogsExceptions;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class UserSourceSettingService
{
    protected $notificationService;

    public function __construct()
    {
        $this->notificationService = new NotificationService;
    }

    use LogsExceptions;

    /**
     * Find or create a setting for the user.
     */
    public function findOrCreateForUser(int $userId, int $sourceId, string $defaultStatus = 'active'): UserSourceSetting
    {
        $setting = UserSourceSetting::withTrashed()
            ->where('user_id', $userId)
            ->where('source_id', $sourceId)
            ->first();

        if ($setting) {
            if ($setting->trashed()) {
                $setting->restore();
            }

            // Also ensure status is reset to default if it was mutated
            if ($setting->status === 'disabled') {
                // Keep current status if it's already one of these?
                // Actually findOrCreate usually implies making it available.
            }

            return $setting;
        }

        return UserSourceSetting::create([
            'user_id' => $userId,
            'source_id' => $sourceId,
            'status' => $defaultStatus,
        ]);
    }

    /**
     * Find a setting for the user.
     */
    public function findForUser(int $userId, int $sourceId): ?UserSourceSetting
    {
        return UserSourceSetting::where('user_id', $userId)
            ->where('source_id', $sourceId)
            ->first();
    }

    /**
     * Find a setting for the user or throw.
     */
    public function findForUserOrFail(int $userId, int $sourceId): UserSourceSetting
    {
        $setting = $this->findForUser($userId, $sourceId);

        if (! $setting) {
            throw new ModelNotFoundException(
                "UserSourceSetting not found for user {$userId} and source {$sourceId}"
            );
        }

        return $setting;
    }

    /**
     * Toggle pin state.
     */
    public function togglePin(int $userId, int $sourceId): array
    {
        try {
            return DB::transaction(function () use ($userId, $sourceId) {
                $setting = $this->findOrCreateForUser($userId, $sourceId);

                if ($setting) {
                    $setting->togglePin();
                    $this->clearUserCache($userId, $sourceId);

                    return [
                        'success' => true,
                        'is_pinned' => $setting->is_pinned,
                        'message' => $setting->is_pinned ? 'Pinned to top' : 'Unpinned',
                    ];
                }

                return ['success' => false, 'message' => 'Setting not found'];
            });
        } catch (\Throwable $e) {
            $this->logException($e, 'togglePin', ['user_id' => $userId, 'source_id' => $sourceId]);

            return [
                'success' => false,
                'is_pinned' => null,
                'message' => 'Unable to toggle pin at the moment',
            ];
        }
    }

    /**
     * Toggle mute state.
     */
    public function toggleFavorite(int $userId, int $sourceId): array
    {
        try {
            return DB::transaction(function () use ($userId, $sourceId) {

                $setting = $this->findOrCreateForUser($userId, $sourceId);

                if ($setting) {
                    // Toggle
                    $setting->is_favorite = ! $setting->is_favorite;
                    $setting->save();

                    $this->clearUserCache($userId, $sourceId);

                    return [
                        'success' => true,
                        'is_favorite' => $setting->is_favorite,
                        'message' => $setting->is_favorite ? 'Added to favorites' : 'Removed from favorites',
                    ];
                }

                return ['success' => false, 'message' => 'Setting not found'];
            });
        } catch (\Throwable $e) {
            $this->logException($e, 'Favorite toggle', ['user_id' => $userId, 'source_id' => $sourceId]);

            return [
                'success' => false,
                'is_favorite' => null,
                'message' => 'An error occurred while toggling favorite.',
            ];
        }
    }

    /**
     * Toggle watchlist state.
     */
    public function toggleWatchlist(int $userId, int $sourceId, string $defaultType = 'all'): array
    {
        try {
            return DB::transaction(function () use ($userId, $sourceId, $defaultType) {
                $setting = $this->findOrCreateForUser($userId, $sourceId);

                if ($setting) {
                    $isActive = false;
                    if ($setting->watchlist_type === null) {
                        $setting->watchlist_type = $defaultType;
                        $isActive = true;
                    } else {
                        $setting->watchlist_type = null;
                        $isActive = false;
                    }
                    $setting->save();

                    $this->clearUserCache($userId, $sourceId);
                    \App\Cache\SpotlightSettingsCache::invalidate($userId);
                    app(\App\Domain\Updates\WatchlistService::class)->clearCache($userId);

                    return [
                        'success' => true,
                        'is_watchlist_active' => $isActive,
                        'message' => $isActive ? 'Added to Watchlist' : 'Removed from Watchlist',
                    ];
                }

                return ['success' => false, 'message' => 'Setting not found'];
            });
        } catch (\Throwable $e) {
            $this->logException($e, 'Watchlist toggle', ['user_id' => $userId, 'source_id' => $sourceId]);

            return [
                'success' => false,
                'is_watchlist_active' => null,
                'message' => 'An error occurred while toggling watchlist.',
            ];
        }
    }

    /**
     * Toggle disable state.
     */
    public function toggleDisable(int $userId, int $sourceId): array
    {
        try {
            return DB::transaction(function () use ($userId, $sourceId) {
                $setting = $this->findOrCreateForUser($userId, $sourceId);

                if ($setting) {
                    $setting->toggleDisable();
                    $this->clearUserCache($userId, $sourceId);

                    return [
                        'success' => true,
                        'is_disabled' => $setting->is_disabled,
                        'message' => $setting->is_disabled ? 'Updates stopped' : 'Updates resumed',
                    ];
                }

                return ['success' => false, 'message' => 'Setting not found'];
            });
        } catch (\Throwable $e) {

            $this->logException($e, 'disable.toggle', [
                'user_id' => $userId,
                'source_id' => $sourceId,
            ]);
            throw $e;
        }
    }

    /**
     * Get the user's pinned sources.
     */
    public function getPinnedSources(int $userId)
    {
        return Cache::remember(
            "user:{$userId}:pinned_sources",
            3600,
            fn () => UserSourceSetting::with('source')
                ->where('user_id', $userId)
                ->pinned()
                ->get()
        );
    }

    /**
     * Get the user's disabled sources.
     */
    public function getDisabledSources(int $userId)
    {
        return Cache::remember(
            "user:{$userId}:disabled_sources",
            3600,
            fn () => UserSourceSetting::with('source')
                ->where('user_id', $userId)
                ->disabled()
                ->get()
        );
    }

    /**
     * Get the user's muted sources.
     */
    public function getFavoriteSources(int $userId)
    {
        return Cache::remember(
            "user:{$userId}:favorite_sources",
            3600,
            fn () => UserSourceSetting::with('source')
                ->where('user_id', $userId)
                ->favorites()
                ->get()
        );
    }

    /**
     * Check whether a source is pinned.
     */
    public function isSourcePinned(int $userId, int $sourceId): bool
    {
        return Cache::remember(
            "user:{$userId}:pinned:{$sourceId}",
            3600,
            fn () => UserSourceSetting::where('user_id', $userId)
                ->where('source_id', $sourceId)
                ->where('is_pinned', true)
                ->exists()
        );
    }

    /**
     * Check whether a source is disabled.
     */
    public function isSourceDisabled(int $userId, int $sourceId): bool
    {
        return Cache::remember(
            "user:{$userId}:disabled:{$sourceId}",
            3600,
            fn () => UserSourceSetting::where('user_id', $userId)
                ->where('source_id', $sourceId)
                ->where('status', 'disabled')
                ->exists()
        );
    }

    /**
     * Record when the source page was opened for the sidebar "new updates" dot.
     * Uses the query builder directly to skip model events and avoid clearing all source caches;
     * only invalidates the favorites cache that displays the dot.
     */
    public function markViewed(int $userId, int $sourceId): void
    {
        UserSourceSetting::where('user_id', $userId)
            ->where('source_id', $sourceId)
            ->whereNull('deleted_at')
            ->update(['last_viewed_at' => now()]);

        FavoritesCache::invalidate($userId);
        WatchedSourcesCache::invalidate($userId);
    }

    /**
     * Clear user caches.
     */
    public function clearUserCache(int $userId, int $sourceId): void
    {
        Cache::forget("user:{$userId}:disabled:{$sourceId}");
        Cache::forget("user:{$userId}:pinned_sources");
        Cache::forget("user:{$userId}:disabled_sources");

        // Clear Spotlight settings and Watchlist caches (preserve SpotlightSnapshotCache to avoid refill)
        \App\Cache\SpotlightSettingsCache::invalidate($userId);
        app(\App\Domain\Updates\WatchlistService::class)->clearCache($userId);

        SourceSettingsChanged::dispatch($userId, $sourceId ?: null);
    }

    /**
     * Create a setting.
     */
    public function createSetting(array $data): UserSourceSetting
    {
        $setting = UserSourceSetting::withTrashed()->where([
            'user_id' => $data['user_id'],
            'source_id' => $data['source_id'],
        ])->first();

        if ($setting) {
            $setting->update(array_merge($data, ['deleted_at' => null]));
        } else {
            $setting = UserSourceSetting::create($data);
        }

        // Trigger notification
        $source = Source::find($data['source_id']);
        $sourceName = $source ? $source->source_name : 'A new source';

        // $this->notificationService->notify(
        //   userId: $data['user_id'],
        //   type: 'source.discovered',
        //   message: "New source discovered: {$sourceName}",
        //   meta: ['source_id' => $data['source_id']],
        //   dedupKey: "source.discovered.{$data['user_id']}.{$data['source_id']}"
        // );

        // Invalidate Spotlight Cache to show new source immediately
        $this->clearUserCache($data['user_id'], $data['source_id']);

        return $setting;
    }

    /**
     * Update a setting.
     */
    public function updateSetting(UserSourceSetting $setting, array $data): bool
    {
        return $setting->update($data);
    }

    /**
     * Delete a setting.
     */
    public function deleteSetting(UserSourceSetting $setting): bool
    {
        return $setting->delete();
    }
}
