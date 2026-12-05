<?php

namespace App\Cache;

use App\Events\Cache\SourcesChanged;
use App\Events\Cache\SourceSettingsChanged;
use App\Events\Cache\UpdatesDeleted;
use App\Events\Cache\UpdatesIngested;
use App\Events\Cache\UpdatesRead;

final class PulseDatasetCache implements UserCache
{
    use TaggedUserCache;

    public static function group(): string
    {
        return 'pulse_dataset';
    }

    public static function ttl(): int
    {
        return 60;
    }

    public static function invalidatedBy(): array
    {
        return [
            UpdatesIngested::class,
            UpdatesRead::class,
            UpdatesDeleted::class,
            SourceSettingsChanged::class,
            SourcesChanged::class,
        ];
    }
}
