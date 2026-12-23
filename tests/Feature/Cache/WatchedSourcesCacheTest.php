<?php

declare(strict_types=1);

use App\Cache\FeedSnapshotCache;
use App\Events\Cache\SourcesChanged;
use App\Events\Cache\SourceSettingsChanged;
use App\Events\Cache\UpdatesDeleted;
use App\Events\Cache\UpdatesIngested;
use App\Events\Cache\UpdatesRead;
use App\Models\ExtractedEmail;
use App\Models\Source;
use App\Models\User;
use App\Models\UserSourceSetting;
use App\Services\SourceService;
use App\Services\UserSourceSettingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;

uses(RefreshDatabase::class);

beforeEach(function () {
    Cache::flush();
});

function createUserWithWatchedSource(bool $watched = true): array
{
    $user = User::factory()->create();
    $source = Source::factory()->create();

    UserSourceSetting::factory()->create([
        'user_id' => $user->id,
        'source_id' => $source->id,
        'status' => 'active',
        'watchlist_type' => $watched ? 'all' : null,
    ]);

    ExtractedEmail::factory()->create([
        'user_id' => $user->id,
        'source_id' => $source->id,
        'sent_at' => now()->subHour(),
        'read_at' => null,
    ]);

    return [$user, $source];
}

it('recomputes watched sources after UpdatesIngested', function () {
    [$user, $source] = createUserWithWatchedSource();

    $sourceService = app(SourceService::class);

    expect($sourceService->getUserWatchedWithCounts($user->id)->first()->unread_emails_count)->toBe(1);

    ExtractedEmail::factory()->create([
        'user_id' => $user->id,
        'source_id' => $source->id,
        'sent_at' => now()->subMinutes(5),
        'read_at' => null,
    ]);

    UpdatesIngested::dispatch($user->id, [$source->id]);

    expect($sourceService->getUserWatchedWithCounts($user->id)->first()->unread_emails_count)->toBe(2);
});

it('recomputes watched sources on cache invalidation events', function (callable $dispatchEvent) {
    [$user, $source] = createUserWithWatchedSource();

    $sourceService = app(SourceService::class);

    expect($sourceService->getUserWatchedWithCounts($user->id)->first()->unread_emails_count)->toBe(1);

    ExtractedEmail::factory()->create([
        'user_id' => $user->id,
        'source_id' => $source->id,
        'sent_at' => now()->subMinutes(5),
        'read_at' => null,
    ]);

    $dispatchEvent($user->id, $source->id);

    expect($sourceService->getUserWatchedWithCounts($user->id)->first()->unread_emails_count)->toBe(2);
})->with([
    'UpdatesRead' => [fn (int $userId) => UpdatesRead::dispatch($userId, 'all')],
    'UpdatesDeleted' => [fn (int $userId) => UpdatesDeleted::dispatch($userId)],
    'SourcesChanged' => [fn (int $userId) => SourcesChanged::dispatch($userId)],
    'SourceSettingsChanged' => [fn (int $userId, int $sourceId) => SourceSettingsChanged::dispatch($userId, $sourceId)],
]);

it('recomputes watched sources on UserSourceSettingService::markViewed without clearing the Spotlight feed snapshot', function () {
    [$user, $source] = createUserWithWatchedSource();

    $sourceService = app(SourceService::class);
    $settingService = app(UserSourceSettingService::class);

    FeedSnapshotCache::put($user->id, ['items' => [['id' => 1]], 'generated_at' => now()->toIso8601String()], 'spotlight');

    $initial = $sourceService->getUserWatchedWithCounts($user->id);
    expect($initial->first()->userSettings->first()->last_viewed_at)->toBeNull();

    $settingService->markViewed($user->id, $source->id);

    $refreshed = $sourceService->getUserWatchedWithCounts($user->id);
    expect($refreshed->first()->userSettings->first()->last_viewed_at)->not->toBeNull()
        ->and(FeedSnapshotCache::get($user->id, 'spotlight'))->not->toBeNull();
});

it('preserves fresh reads for getUserWatchedWithCounts(useCache: false)', function () {
    [$user, $source] = createUserWithWatchedSource();

    $sourceService = app(SourceService::class);

    expect($sourceService->getUserWatchedWithCounts($user->id))->toHaveCount(1);

    ExtractedEmail::factory()->create([
        'user_id' => $user->id,
        'source_id' => $source->id,
        'sent_at' => now()->subMinutes(2),
        'read_at' => null,
    ]);

    expect($sourceService->getUserWatchedWithCounts($user->id, useCache: false)->first()->unread_emails_count)->toBe(2);
});

it('reflects UserSourceSettingService::toggleWatchlist across on-off-on journey', function () {
    [$user, $source] = createUserWithWatchedSource(watched: false);

    $sourceService = app(SourceService::class);
    $settingService = app(UserSourceSettingService::class);

    expect($sourceService->getUserWatchedWithCounts($user->id)->pluck('id')->all())->not->toContain($source->id);

    $settingService->toggleWatchlist($user->id, $source->id);
    expect($sourceService->getUserWatchedWithCounts($user->id)->pluck('id')->all())->toContain($source->id);

    $settingService->toggleWatchlist($user->id, $source->id);
    expect($sourceService->getUserWatchedWithCounts($user->id)->pluck('id')->all())->not->toContain($source->id);

    $settingService->toggleWatchlist($user->id, $source->id);
    expect($sourceService->getUserWatchedWithCounts($user->id)->pluck('id')->all())->toContain($source->id);
});
