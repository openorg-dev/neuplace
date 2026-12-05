<?php

namespace Tests\Feature\Cache\Fakes;

use App\Cache\TaggedUserCache;
use App\Cache\UserCache;
use App\Events\Cache\SourcesChanged;

class FakeGroupUserCache implements UserCache
{
    use TaggedUserCache {
        invalidate as protected traitInvalidate;
    }

    public static int $invalidateCalls = 0;

    public static function reset(): void
    {
        self::$invalidateCalls = 0;
    }

    public static function group(): string
    {
        return 'fake_group';
    }

    public static function flushesGroup(): bool
    {
        return true;
    }

    public static function invalidatedBy(): array
    {
        return [
            SourcesChanged::class,
        ];
    }

    public static function invalidate(int $userId): void
    {
        self::$invalidateCalls++;

        static::traitInvalidate($userId);
    }
}
