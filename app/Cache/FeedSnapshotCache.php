<?php

namespace App\Cache;

use App\Events\Cache\UserCacheEvent;

/**
 * The list a user is looking at in one feed section (Pulse, Spotlight), plus the items
 * waiting behind the "new items" banner. One entry per user and section: the section name
 * is the key suffix. TTL-only on purpose: new mail must not reshuffle a list that is on screen.
 */
final class FeedSnapshotCache implements UserCache
{
    use TaggedUserCache;

    public static function group(): string
    {
        return 'feed_snapshot';
    }

    public static function flushesGroup(): bool
    {
        return true;
    }

    public static function ttl(): int
    {
        return (int) config('feed.snapshot_ttl_hours', 6) * 3600;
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
