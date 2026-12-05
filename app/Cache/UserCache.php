<?php

namespace App\Cache;

use App\Events\Cache\UserCacheEvent;

interface UserCache
{
    /**
     * Event classes that invalidate this cache.
     * An empty array marks an intentional TTL-only cache.
     *
     * @return array<int, class-string<UserCacheEvent>>
     */
    public static function invalidatedBy(): array;

    /**
     * Whether this cache should be invalidated for the specific event instance.
     */
    public static function invalidatesOn(UserCacheEvent $event): bool;

    /**
     * Invalidate cached entries for the given user.
     */
    public static function invalidate(int $userId): void;
}
