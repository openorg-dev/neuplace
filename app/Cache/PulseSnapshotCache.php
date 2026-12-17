<?php

namespace App\Cache;

use App\Events\Cache\UserCacheEvent;

/**
 * The Pulse list a user is looking at, plus the items waiting behind the "new items" banner.
 * TTL-only on purpose: new mail must not reshuffle a list that is on screen.
 */
final class PulseSnapshotCache implements UserCache
{
    use TaggedUserCache;

    public static function group(): string
    {
        return 'pulse_snapshot';
    }

    public static function ttl(): int
    {
        return (int) config('pulse.snapshot_ttl_hours', 6) * 3600;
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
