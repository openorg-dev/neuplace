<?php

namespace App\Cache;

use App\Events\Cache\SourcesChanged;
use App\Events\Cache\SourceSettingsChanged;
use App\Events\Cache\UpdatesDeleted;
use App\Events\Cache\UpdatesIngested;
use App\Events\Cache\UpdatesRead;

final class WatchedSourcesCache implements UserCache
{
    use TaggedUserCache;

    public static function group(): string
    {
        return 'watched_sources';
    }

    public static function ttl(): int
    {
        return 600;
    }

    public static function invalidatedBy(): array
    {
        return [
            UpdatesIngested::class,
            UpdatesRead::class,
            UpdatesDeleted::class,
            SourcesChanged::class,
            SourceSettingsChanged::class,
        ];
    }
}
