<?php

namespace App\Cache;

use App\Events\Cache\SourcesChanged;
use App\Events\Cache\UpdatesDeleted;

final class ReminderPagesCache implements UserCache
{
    use TaggedUserCache;

    public static function group(): string
    {
        return 'reminders';
    }

    public static function flushesGroup(): bool
    {
        return true;
    }

    public static function ttl(): int
    {
        return 600;
    }

    public static function invalidatedBy(): array
    {
        return [
            SourcesChanged::class,
            UpdatesDeleted::class,
        ];
    }
}
