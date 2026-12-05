<?php

namespace App\Cache;

use App\Events\Cache\SourcesChanged;
use App\Events\Cache\SourceSettingsChanged;
use App\Events\Cache\UpdatesDeleted;
use App\Events\Cache\UpdatesRead;

final class SourceSpotlightCache implements UserCache
{
    use TaggedUserCache;

    public static function group(): string
    {
        return 'spotlight_sources';
    }

    public static function flushesGroup(): bool
    {
        return true;
    }

    public static function ttl(): int
    {
        return 900;
    }

    public static function invalidatedBy(): array
    {
        return [
            UpdatesRead::class,
            UpdatesDeleted::class,
            SourcesChanged::class,
            SourceSettingsChanged::class,
        ];
    }
}
