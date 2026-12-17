<?php

use App\Cache\ActiveTagsCache;
use App\Cache\FavoritesCache;
use App\Cache\FeedSnapshotCache;
use App\Cache\PulseDatasetCache;
use App\Cache\PulseInsightsCache;
use App\Cache\PulseSnapshotCache;
use App\Cache\ReminderPagesCache;
use App\Cache\SourceListCache;
use App\Cache\SourceSpotlightCache;
use App\Cache\SpotlightSettingsCache;
use App\Cache\SpotlightSnapshotCache;
use App\Cache\WatchedSourcesCache;
use App\Cache\WatchlistCache;

return [
    /*
    |--------------------------------------------------------------------------
    | Registered User Caches
    |--------------------------------------------------------------------------
    |
    | Each class listed here must implement App\Cache\UserCache. The
    | InvalidateUserCaches subscriber checks this list whenever a
    | UserCacheEvent is dispatched and invalidates matching caches.
    |
    */
    'caches' => [
        WatchlistCache::class,
        PulseDatasetCache::class,
        PulseInsightsCache::class,
        PulseSnapshotCache::class,
        FeedSnapshotCache::class,
        SpotlightSnapshotCache::class,
        SpotlightSettingsCache::class,
        SourceListCache::class,
        ActiveTagsCache::class,
        FavoritesCache::class,
        WatchedSourcesCache::class,
        SourceSpotlightCache::class,
        ReminderPagesCache::class,
    ],
];
