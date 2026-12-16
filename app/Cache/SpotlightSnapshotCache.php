<?php

namespace App\Cache;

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
        return [];
    }

    public static function invalidatesOn(UserCacheEvent $event): bool
    {
        return false;
    }
}
