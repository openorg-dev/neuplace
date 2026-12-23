<?php

declare(strict_types=1);

use App\Cache\FeedSnapshotCache;
use App\Cache\SpotlightSettingsCache;
use App\Events\Cache\SourcesChanged;
use App\Events\Cache\SourceSettingsChanged;
use App\Events\Cache\UpdatesDeleted;
use App\Events\Cache\UpdatesIngested;
use App\Events\Cache\UpdatesRead;
use App\Events\Cache\UserPreferencesChanged;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;

uses(RefreshDatabase::class);

beforeEach(function () {
    Cache::flush();
});

it('invalidates the Spotlight feed snapshot only for matching events and UpdatesRead scopes', function (
    callable $dispatch,
    bool $shouldInvalidate
) {
    $userId = 42;
    $snapshot = [
        'items' => [['id' => 1, 'type' => 'update', 'subject' => 'Cached']],
        'ids' => [1],
        'generated_at' => now()->subMinutes(5)->toIso8601String(),
    ];

    FeedSnapshotCache::put($userId, $snapshot, 'spotlight');

    $dispatch($userId);

    $after = FeedSnapshotCache::get($userId, 'spotlight');

    if ($shouldInvalidate) {
        expect($after)->toBeNull();
    } else {
        expect($after)->toBe($snapshot);
    }
})->with([
    'UpdatesRead all' => [fn (int $id) => UpdatesRead::dispatch($id, 'all'), false],
    'UpdatesRead source' => [fn (int $id) => UpdatesRead::dispatch($id, 'source'), false],
    'UpdatesRead watchlist' => [fn (int $id) => UpdatesRead::dispatch($id, 'watchlist'), false],
    'UpdatesRead single' => [fn (int $id) => UpdatesRead::dispatch($id, 'single'), false],
    'UpdatesRead auto' => [fn (int $id) => UpdatesRead::dispatch($id, 'auto'), false],
    'UpdatesRead favorites' => [fn (int $id) => UpdatesRead::dispatch($id, 'favorites'), false],
    'SourceSettingsChanged' => [fn (int $id) => SourceSettingsChanged::dispatch($id, 99), false],
    'UpdatesIngested' => [fn (int $id) => UpdatesIngested::dispatch($id, [1]), false],
    'UpdatesDeleted' => [fn (int $id) => UpdatesDeleted::dispatch($id), false],
    'SourcesChanged' => [fn (int $id) => SourcesChanged::dispatch($id), false],
    'UserPreferencesChanged' => [fn (int $id) => UserPreferencesChanged::dispatch($id), false],
]);

it('invalidates SpotlightSettingsCache on SourceSettingsChanged and SourcesChanged while keeping snapshot on SourcesChanged', function () {
    $userId = 7;
    $snapshot = [
        'items' => [['id' => 10, 'type' => 'update']],
        'ids' => [10],
        'generated_at' => now()->toIso8601String(),
    ];

    FeedSnapshotCache::put($userId, $snapshot, 'spotlight');

    $mutedCalls = 0;
    $watchlistCalls = 0;
    $weightsCalls = 0;

    SpotlightSettingsCache::remember($userId, function () use (&$mutedCalls) {
        $mutedCalls++;

        return [1];
    }, 'muted');
    SpotlightSettingsCache::remember($userId, function () use (&$watchlistCalls) {
        $watchlistCalls++;

        return [2];
    }, 'watchlist');
    SpotlightSettingsCache::remember($userId, function () use (&$weightsCalls) {
        $weightsCalls++;

        return [3 => 0.5];
    }, 'weights');

    SourcesChanged::dispatch($userId);

    expect(FeedSnapshotCache::get($userId, 'spotlight'))->toBe($snapshot);

    expect(SpotlightSettingsCache::remember($userId, function () use (&$mutedCalls) {
        $mutedCalls++;

        return [11];
    }, 'muted'))->toBe([11])
        ->and(SpotlightSettingsCache::remember($userId, function () use (&$watchlistCalls) {
            $watchlistCalls++;

            return [22];
        }, 'watchlist'))->toBe([22])
        ->and(SpotlightSettingsCache::remember($userId, function () use (&$weightsCalls) {
            $weightsCalls++;

            return [3 => 1.0];
        }, 'weights'))->toBe([3 => 1.0])
        ->and($mutedCalls)->toBe(2)
        ->and($watchlistCalls)->toBe(2)
        ->and($weightsCalls)->toBe(2);

    SourceSettingsChanged::dispatch($userId, 3);

    expect(FeedSnapshotCache::get($userId, 'spotlight'))->toBe($snapshot)
        ->and(SpotlightSettingsCache::remember($userId, function () use (&$weightsCalls) {
            $weightsCalls++;

            return [3 => 0.25];
        }, 'weights'))->toBe([3 => 0.25])
        ->and($weightsCalls)->toBe(3);
});
