<?php

use App\Cache\UserCacheTags;
use App\Events\Cache\SourcesChanged;
use App\Events\Cache\SourceSettingsChanged;
use App\Events\Cache\UpdatesDeleted;
use App\Events\Cache\UpdatesIngested;
use App\Events\Cache\UpdatesRead;
use App\Events\Cache\UserCacheEvent;
use App\Events\Cache\UserPreferencesChanged;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;

it('builds user and user-group tags consistently', function () {
    expect(UserCacheTags::for(42, 'sources'))->toBe([
        'user:42',
        'user:42:sources',
    ]);

    expect(UserCacheTags::userTag(42))->toBe('user:42')
        ->and(UserCacheTags::groupTag(42, 'sources'))->toBe('user:42:sources');
});

it('defines all six cache events as after-commit non-broadcasting UserCacheEvents', function (
    string $eventClass,
    callable $factory,
    int $expectedUserId
) {
    $event = $factory();

    expect($event)->toBeInstanceOf(UserCacheEvent::class)
        ->and($event)->toBeInstanceOf(ShouldDispatchAfterCommit::class)
        ->and($event)->not->toBeInstanceOf(ShouldBroadcast::class)
        ->and($event->userId())->toBe($expectedUserId);
})->with([
    'UpdatesIngested' => [UpdatesIngested::class, fn () => new UpdatesIngested(7, [1, 2]), 7],
    'UpdatesRead' => [UpdatesRead::class, fn () => new UpdatesRead(8, 'all'), 8],
    'UpdatesDeleted' => [UpdatesDeleted::class, fn () => new UpdatesDeleted(12), 12],
    'SourceSettingsChanged' => [SourceSettingsChanged::class, fn () => new SourceSettingsChanged(9, 12), 9],
    'SourcesChanged' => [SourcesChanged::class, fn () => new SourcesChanged(10), 10],
    'UserPreferencesChanged' => [UserPreferencesChanged::class, fn () => new UserPreferencesChanged(11), 11],
]);
