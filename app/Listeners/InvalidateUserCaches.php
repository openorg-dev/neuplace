<?php

namespace App\Listeners;

use App\Cache\UserCache;
use App\Events\Cache\SourcesChanged;
use App\Events\Cache\SourceSettingsChanged;
use App\Events\Cache\UpdatesDeleted;
use App\Events\Cache\UpdatesIngested;
use App\Events\Cache\UpdatesRead;
use App\Events\Cache\UserCacheEvent;
use App\Events\Cache\UserPreferencesChanged;
use Illuminate\Events\Dispatcher;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;
use Throwable;

class InvalidateUserCaches
{
    /**
     * Register the listeners for the subscriber.
     *
     * Method name intentionally avoids the "handle*" prefix so Laravel 12's
     * event auto-discovery does not register a duplicate listener alongside
     * Event::subscribe().
     *
     * @return array<class-string<UserCacheEvent>, string>
     */
    public function subscribe(Dispatcher $events): array
    {
        return [
            UpdatesIngested::class => 'onCacheEvent',
            UpdatesRead::class => 'onCacheEvent',
            UpdatesDeleted::class => 'onCacheEvent',
            SourceSettingsChanged::class => 'onCacheEvent',
            SourcesChanged::class => 'onCacheEvent',
            UserPreferencesChanged::class => 'onCacheEvent',
        ];
    }

    public function onCacheEvent(UserCacheEvent $event): void
    {
        $eventClass = $event::class;
        $userId = $event->userId();

        /** @var array<int, class-string<UserCache>> $caches */
        $caches = config('user-caches.caches', []);

        foreach ($caches as $cacheClass) {
            if (! is_string($cacheClass) || ! is_subclass_of($cacheClass, UserCache::class)) {
                $invalid = is_string($cacheClass) ? $cacheClass : get_debug_type($cacheClass);
                report(new InvalidArgumentException("Registered cache [{$invalid}] must implement ".UserCache::class.'.'));
                Log::warning('Invalid user cache registration', [
                    'cache' => $invalid,
                    'event' => $eventClass,
                ]);

                continue;
            }

            if (! in_array($eventClass, $cacheClass::invalidatedBy(), true)) {
                continue;
            }

            if (! $cacheClass::invalidatesOn($event)) {
                continue;
            }

            try {
                $cacheClass::invalidate($userId);
            } catch (Throwable $e) {
                $driver = (string) config('cache.default');

                report($e);
                Log::warning('User cache invalidation failed', [
                    'cache' => $cacheClass,
                    'event' => $eventClass,
                    'user_id' => $userId,
                    'driver' => $driver,
                    'error' => $e->getMessage(),
                ]);
            }
        }
    }
}
