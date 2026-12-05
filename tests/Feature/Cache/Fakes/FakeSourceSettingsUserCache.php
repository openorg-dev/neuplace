<?php

namespace Tests\Feature\Cache\Fakes;

use App\Cache\TaggedUserCache;
use App\Cache\UserCache;
use App\Events\Cache\SourceSettingsChanged;

class FakeSourceSettingsUserCache implements UserCache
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
        return 'fake_source_settings';
    }

    public static function invalidatedBy(): array
    {
        return [
            SourceSettingsChanged::class,
        ];
    }

    public static function invalidate(int $userId): void
    {
        self::$invalidateCalls++;

        static::traitInvalidate($userId);
    }
}
