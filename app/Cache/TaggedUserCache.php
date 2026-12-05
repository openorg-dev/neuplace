<?php

namespace App\Cache;

use App\Events\Cache\UserCacheEvent;
use Closure;
use Illuminate\Support\Facades\Cache;
use LogicException;

trait TaggedUserCache
{
    abstract public static function group(): string;

    public static function key(int $userId, string $suffix = ''): string
    {
        $base = "user:{$userId}:".static::group();

        return $suffix !== '' ? "{$base}:{$suffix}" : $base;
    }

    public static function ttl(): int
    {
        return 300;
    }

    public static function flushesGroup(): bool
    {
        return false;
    }

    public static function invalidatesOn(UserCacheEvent $event): bool
    {
        return true;
    }

    public static function get(int $userId, string $suffix = ''): mixed
    {
        static::assertSuffixAllowed($suffix);

        return Cache::tags(UserCacheTags::for($userId, static::group()))
            ->get(static::key($userId, $suffix));
    }

    public static function put(int $userId, mixed $value, string $suffix = ''): bool
    {
        static::assertSuffixAllowed($suffix);

        return Cache::tags(UserCacheTags::for($userId, static::group()))
            ->put(static::key($userId, $suffix), $value, static::ttl());
    }

    /**
     * Known race: a computation running concurrently with an invalidation event
     * may write a stale value that persists until TTL expires; keep TTL short.
     *
     * @template TValue
     *
     * @param  Closure(): TValue  $fn
     * @return TValue
     */
    public static function remember(int $userId, Closure $fn, string $suffix = ''): mixed
    {
        static::assertSuffixAllowed($suffix);

        return Cache::tags(UserCacheTags::for($userId, static::group()))
            ->remember(static::key($userId, $suffix), static::ttl(), $fn);
    }

    private static function assertSuffixAllowed(string $suffix): void
    {
        if ($suffix !== '' && ! static::flushesGroup()) {
            throw new LogicException(static::class.' does not support cache key suffixes unless flushesGroup() is true.');
        }
    }

    public static function invalidate(int $userId): void
    {
        if (static::flushesGroup()) {
            // Flush only the group tag so other groups for the same user remain intact.
            Cache::tags(UserCacheTags::groupTag($userId, static::group()))->flush();

            return;
        }

        Cache::tags(UserCacheTags::for($userId, static::group()))
            ->forget(static::key($userId));
    }
}
