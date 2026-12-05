<?php

namespace App\Cache;

use App\Events\Cache\SourceSettingsChanged;
use App\Events\Cache\UpdatesRead;
use App\Events\Cache\UserCacheEvent;

final class SpotlightSnapshotCache implements UserCache
{
    use TaggedUserCache;

    public static function group(): string
    {
        return 'spotlight_v'.config('spotlight.cache_version', 6);
    }

    public static function ttl(): int
    {
        return (int) config('spotlight.guardrails.cache_duration_hours', 6) * 3600;
    }

    public static function invalidatedBy(): array
    {
        return [
            UpdatesRead::class,
            SourceSettingsChanged::class,
        ];
    }

    public static function invalidatesOn(UserCacheEvent $event): bool
    {
        if ($event instanceof UpdatesRead) {
            return in_array($event->scope, ['all', 'source', 'watchlist'], true);
        }

        return true;
    }
}
