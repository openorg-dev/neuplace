<?php

use App\Cache\PulseInsightsCache;
use App\Cache\UserCache;
use App\Events\Cache\SourcesChanged;
use App\Events\Cache\SourceSettingsChanged;
use App\Events\Cache\UpdatesDeleted;
use App\Events\Cache\UpdatesIngested;
use App\Events\Cache\UpdatesRead;
use App\Events\Cache\UserPreferencesChanged;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Tests\Feature\Cache\Fakes\FakeGroupUserCache;
use Tests\Feature\Cache\Fakes\FakePreferencesUserCache;
use Tests\Feature\Cache\Fakes\FakeSingleUserCache;

const KNOWN_USER_CACHE_EVENTS = [
    UpdatesIngested::class,
    UpdatesRead::class,
    UpdatesDeleted::class,
    SourceSettingsChanged::class,
    SourcesChanged::class,
    UserPreferencesChanged::class,
];

beforeEach(function () {
    Cache::flush();
    FakeSingleUserCache::reset();
    FakeGroupUserCache::reset();
    FakePreferencesUserCache::reset();

    config([
        'user-caches.caches' => [
            FakeSingleUserCache::class,
            FakeGroupUserCache::class,
            FakePreferencesUserCache::class,
        ],
    ]);
});

it('invalidates single-key cache written with remember when a matching event is dispatched', function () {
    $computations = 0;

    $first = FakeSingleUserCache::remember(1, function () use (&$computations) {
        $computations++;

        return 'v1';
    });

    $cached = FakeSingleUserCache::remember(1, function () use (&$computations) {
        $computations++;

        return 'v2';
    });

    expect($first)->toBe('v1')
        ->and($cached)->toBe('v1')
        ->and($computations)->toBe(1);

    UpdatesIngested::dispatch(1, [10, 20]);

    $afterEvent = FakeSingleUserCache::remember(1, function () use (&$computations) {
        $computations++;

        return 'v2';
    });

    expect($afterEvent)->toBe('v2')
        ->and($computations)->toBe(2);
});

it('dispatches each of the five cache events to matching caches exactly once', function (
    callable $dispatch,
    string $expectedFakeClass
) {
    $dispatch();

    expect($expectedFakeClass::$invalidateCalls)->toBe(1);
})->with([
    'UpdatesIngested' => [fn () => UpdatesIngested::dispatch(1, [10]), FakeSingleUserCache::class],
    'UpdatesRead' => [fn () => UpdatesRead::dispatch(1, 'all'), FakeSingleUserCache::class],
    'SourcesChanged' => [fn () => SourcesChanged::dispatch(1), FakeGroupUserCache::class],
    'SourceSettingsChanged' => [fn () => SourceSettingsChanged::dispatch(1, 5), FakePreferencesUserCache::class],
    'UserPreferencesChanged' => [fn () => UserPreferencesChanged::dispatch(1), FakePreferencesUserCache::class],
]);

it('keeps cache intact when an unrelated event is dispatched', function () {
    $computations = 0;

    FakeSingleUserCache::remember(1, function () use (&$computations) {
        $computations++;

        return 'v1';
    });

    UserPreferencesChanged::dispatch(1);

    $result = FakeSingleUserCache::remember(1, function () use (&$computations) {
        $computations++;

        return 'v2';
    });

    expect($result)->toBe('v1')
        ->and($computations)->toBe(1)
        ->and(FakeSingleUserCache::$invalidateCalls)->toBe(0);
});

it('keeps another user cache intact when an event is dispatched for a specific user', function () {
    $user1Computations = 0;
    $user2Computations = 0;

    FakeSingleUserCache::remember(1, function () use (&$user1Computations) {
        $user1Computations++;

        return 'u1-v1';
    });

    FakeSingleUserCache::remember(2, function () use (&$user2Computations) {
        $user2Computations++;

        return 'u2-v1';
    });

    UpdatesIngested::dispatch(1, [5]);

    $u1After = FakeSingleUserCache::remember(1, function () use (&$user1Computations) {
        $user1Computations++;

        return 'u1-v2';
    });

    $u2After = FakeSingleUserCache::remember(2, function () use (&$user2Computations) {
        $user2Computations++;

        return 'u2-v2';
    });

    expect($u1After)->toBe('u1-v2')
        ->and($user1Computations)->toBe(2)
        ->and($u2After)->toBe('u2-v1')
        ->and($user2Computations)->toBe(1);
});

it('invalidates all suffix variants in a group cache without wiping other groups for the same user', function () {
    $groupCalls = 0;
    $singleCalls = 0;

    FakeGroupUserCache::remember(1, function () use (&$groupCalls) {
        $groupCalls++;

        return 'page-1-v1';
    }, 'page:1');

    FakeGroupUserCache::remember(1, function () use (&$groupCalls) {
        $groupCalls++;

        return 'page-2-v1';
    }, 'page:2');

    FakeSingleUserCache::remember(1, function () use (&$singleCalls) {
        $singleCalls++;

        return 'single-v1';
    });

    SourcesChanged::dispatch(1);

    $page1After = FakeGroupUserCache::remember(1, function () use (&$groupCalls) {
        $groupCalls++;

        return 'page-1-v2';
    }, 'page:1');

    $page2After = FakeGroupUserCache::remember(1, function () use (&$groupCalls) {
        $groupCalls++;

        return 'page-2-v2';
    }, 'page:2');

    $singleAfter = FakeSingleUserCache::remember(1, function () use (&$singleCalls) {
        $singleCalls++;

        return 'single-v2';
    });

    expect($page1After)->toBe('page-1-v2')
        ->and($page2After)->toBe('page-2-v2')
        ->and($groupCalls)->toBe(4)
        ->and($singleAfter)->toBe('single-v1')
        ->and($singleCalls)->toBe(1)
        ->and(FakeGroupUserCache::$invalidateCalls)->toBe(1);
});

it('validates that registered caches implement UserCache, reference only known events, and have unique groups', function (array $caches) {
    $groups = [];

    foreach ($caches as $cacheClass) {
        expect(is_subclass_of($cacheClass, UserCache::class))->toBeTrue();

        foreach ($cacheClass::invalidatedBy() as $eventClass) {
            expect(KNOWN_USER_CACHE_EVENTS)->toContain($eventClass);
        }

        if (method_exists($cacheClass, 'group')) {
            $groups[] = $cacheClass::group();
        }
    }

    expect($groups)->toHaveCount(count(array_unique($groups)));
})->with([
    'real config' => [(require __DIR__.'/../../../config/user-caches.php')['caches']],
    'fake config' => [[
        FakeSingleUserCache::class,
        FakeGroupUserCache::class,
        FakePreferencesUserCache::class,
    ]],
]);

it('reports and logs a warning for invalid cache class registrations without skipping valid caches', function () {
    $reported = [];
    $originalHandler = app(ExceptionHandler::class);

    app()->instance(ExceptionHandler::class, new class($originalHandler, $reported) implements ExceptionHandler
    {
        public function __construct(
            private ExceptionHandler $inner,
            private array &$reported,
        ) {}

        public function report(Throwable $e): void
        {
            $this->reported[] = $e;
        }

        public function shouldReport(Throwable $e): bool
        {
            return $this->inner->shouldReport($e);
        }

        public function render($request, Throwable $e)
        {
            return $this->inner->render($request, $e);
        }

        public function renderForConsole($output, Throwable $e): void
        {
            $this->inner->renderForConsole($output, $e);
        }
    });

    Log::spy();

    config([
        'user-caches.caches' => [
            stdClass::class,
            FakeSingleUserCache::class,
        ],
    ]);

    try {
        UpdatesIngested::dispatch(1, [99]);
    } finally {
        app()->instance(ExceptionHandler::class, $originalHandler);
    }

    expect($reported)->toHaveCount(1)
        ->and($reported[0])->toBeInstanceOf(InvalidArgumentException::class)
        ->and(FakeSingleUserCache::$invalidateCalls)->toBe(1);

    Log::shouldHaveReceived('warning')
        ->once()
        ->withArgs(function (string $message, array $context) {
            return $message === 'Invalid user cache registration'
                && $context['cache'] === stdClass::class;
        });
});

it('reports and logs a warning without crashing the dispatcher when cache driver does not support tags', function () {
    $reported = [];
    $originalHandler = app(ExceptionHandler::class);

    app()->instance(ExceptionHandler::class, new class($originalHandler, $reported) implements ExceptionHandler
    {
        public function __construct(
            private ExceptionHandler $inner,
            private array &$reported,
        ) {}

        public function report(Throwable $e): void
        {
            $this->reported[] = $e;
        }

        public function shouldReport(Throwable $e): bool
        {
            return $this->inner->shouldReport($e);
        }

        public function render($request, Throwable $e)
        {
            return $this->inner->render($request, $e);
        }

        public function renderForConsole($output, Throwable $e): void
        {
            $this->inner->renderForConsole($output, $e);
        }
    });

    Log::spy();

    config(['cache.default' => 'file']);
    Cache::setDefaultDriver('file');

    try {
        UpdatesIngested::dispatch(1, [99]);
    } finally {
        Cache::setDefaultDriver('array');
        app()->instance(ExceptionHandler::class, $originalHandler);
    }

    expect($reported)->toHaveCount(1)
        ->and($reported[0])->toBeInstanceOf(BadMethodCallException::class);

    Log::shouldHaveReceived('warning')
        ->once()
        ->withArgs(function (string $message, array $context) {
            return $message === 'User cache invalidation failed'
                && $context['cache'] === FakeSingleUserCache::class
                && $context['driver'] === 'file';
        });
});

it('adjusts PulseInsightsCache ttl based on pulse.debug config', function () {
    config(['pulse.debug' => false]);
    expect(PulseInsightsCache::ttl())->toBe(90);

    config(['pulse.debug' => true]);
    expect(PulseInsightsCache::ttl())->toBe(10);
});
