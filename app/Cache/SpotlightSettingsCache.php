<?php

namespace App\Cache;

use App\Events\Cache\SourcesChanged;
use App\Events\Cache\SourceSettingsChanged;

final class SpotlightSettingsCache implements UserCache
{
    use TaggedUserCache;

    public static function group(): string
    {
        return 'spotlight_settings';
    }

    public static function flushesGroup(): bool
    {
        return true;
    }

    public static function ttl(): int
    {
        return 300;
    }

    public static function invalidatedBy(): array
    {
        return [
            SourceSettingsChanged::class,
            SourcesChanged::class,
        ];
    }
}
