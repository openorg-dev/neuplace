<?php

declare(strict_types=1);

use App\Cache\PulseDatasetCache;
use App\Cache\PulseInsightsCache;
use App\Cache\WatchlistCache;
use App\Domain\Updates\WatchlistService;
use App\Enums\SourceOrigin;
use App\Enums\SourceType;
use App\Jobs\CleanupUserEmailsJob;
use App\Jobs\FinalizeOnboardingJob;
use App\Jobs\PermanentDeleteTrashJob;
use App\Jobs\ProcessSyncGmail;
use App\Jobs\RemoveYouTubeSources;
use App\Jobs\SyncRssFeedsJob;
use App\Models\ExtractedEmail;
use App\Models\Integration;
use App\Models\Source;
use App\Models\User;
use App\Models\UserSourceSetting;
use App\Services\BulkActionService;
use App\Services\EmailExtractionService;
use App\Services\Feed\FeedDataBuilder;
use App\Services\NotificationService;
use App\Services\RssDeleteService;
use App\Services\RssExtractionService;
use App\Services\SourceService;
use App\Services\UpdateService;
use App\Services\UserSourceSettingService;
use App\Traits\HandlesUpdateNavigation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\Feature\Cache\Fakes\FakeGroupUserCache;
use Tests\Feature\Cache\Fakes\FakeSourceSettingsUserCache;
use Tests\Feature\Cache\Fakes\FakeUpdatesDeletedUserCache;

uses(RefreshDatabase::class);

beforeEach(function () {
    Cache::flush();
    FakeUpdatesDeletedUserCache::reset();
    FakeSourceSettingsUserCache::reset();
    FakeGroupUserCache::reset();
});

it('invalidates Watchlist cache server-side after ProcessSyncGmail ingests emails without Livewire', function () {
    $user = User::factory()->create();
    Integration::create([
        'user_id' => $user->id,
        'provider' => 'gmail',
        'status' => 'connected',
        'phase' => 'done',
    ]);

    $source = Source::factory()->create(['source_type' => SourceType::Email]);
    UserSourceSetting::factory()->create([
        'user_id' => $user->id,
        'source_id' => $source->id,
        'status' => 'active',
        'watchlist_type' => 'high',
    ]);

    $watchlist = app(WatchlistService::class);
    expect($watchlist->getItems($user->id))->toBe([]);

    PulseDatasetCache::remember($user->id, fn () => 'stale-dataset');

    $extractionMock = Mockery::mock(EmailExtractionService::class);
    $extractionMock->shouldReceive('extractEmailsForUser')
        ->once()
        ->andReturnUsing(function () use ($user, $source) {
            ExtractedEmail::factory()->create([
                'user_id' => $user->id,
                'source_id' => $source->id,
                'subject' => 'Synced Gmail Watchlist Item',
                'sent_at' => now()->subMinute(),
                'read_at' => null,
            ]);

            return [
                'processed' => 1,
                'affected_sources' => [$source->id],
            ];
        });

    (new ProcessSyncGmail($user->id))->handle($extractionMock);

    $items = $watchlist->getItems($user->id);
    expect($items)->toHaveCount(1)
        ->and($items[0]['subject'])->toBe('Synced Gmail Watchlist Item')
        ->and(PulseDatasetCache::remember($user->id, fn () => 'fresh-dataset'))->toBe('fresh-dataset');
});

it('does not invalidate caches when ProcessSyncGmail processes zero emails', function () {
    $user = User::factory()->create();
    Integration::create([
        'user_id' => $user->id,
        'provider' => 'gmail',
        'status' => 'connected',
        'phase' => 'done',
    ]);

    WatchlistCache::remember($user->id, fn () => ['cached']);
    PulseDatasetCache::remember($user->id, fn () => 'cached-dataset');

    $extractionMock = Mockery::mock(EmailExtractionService::class);
    $extractionMock->shouldReceive('extractEmailsForUser')
        ->once()
        ->andReturn([
            'processed' => 0,
            'affected_sources' => [],
        ]);

    (new ProcessSyncGmail($user->id))->handle($extractionMock);

    expect(WatchlistCache::remember($user->id, fn () => ['recomputed']))->toBe(['cached'])
        ->and(PulseDatasetCache::remember($user->id, fn () => 'recomputed-dataset'))->toBe('cached-dataset');
});

it('invalidates Watchlist cache for all subscribed users after SyncRssFeedsJob without Livewire', function () {
    $source = Source::factory()->create([
        'source_type' => SourceType::Rss,
        'feed_url' => 'https://example.com/feed.xml',
    ]);

    $userA = User::factory()->create();
    $userB = User::factory()->create();

    foreach ([$userA, $userB] as $user) {
        UserSourceSetting::factory()->create([
            'user_id' => $user->id,
            'source_id' => $source->id,
            'status' => 'active',
            'watchlist_type' => 'high',
            'created_at' => now()->subWeek(),
        ]);
    }

    $watchlist = app(WatchlistService::class);
    expect($watchlist->getItems($userA->id))->toBe([])
        ->and($watchlist->getItems($userB->id))->toBe([]);

    $rssMock = Mockery::mock(RssExtractionService::class);
    $rssMock->shouldReceive('fetch')
        ->once()
        ->andReturn(collect([[
            'source_id' => $source->id,
            'source_type' => SourceType::Rss->value,
            'message_id' => 'rss-msg-1',
            'subject' => 'Fresh RSS Watchlist Item',
            'sender_name' => 'Feed',
            'sender_email' => 'feed@example.com',
            'sent_at' => now()->subMinutes(5),
        ]]));

    (new SyncRssFeedsJob($source))->handle($rssMock);

    expect($watchlist->getItems($userA->id))->toHaveCount(1)
        ->and($watchlist->getItems($userA->id)[0]['subject'])->toBe('Fresh RSS Watchlist Item')
        ->and($watchlist->getItems($userB->id))->toHaveCount(1)
        ->and($watchlist->getItems($userB->id)[0]['subject'])->toBe('Fresh RSS Watchlist Item');
});

it('invalidates Watchlist and Pulse caches on UpdateService::markAllAsRead only when rows are updated', function () {
    $user = User::factory()->create();
    $source = Source::factory()->create();
    UserSourceSetting::factory()->create([
        'user_id' => $user->id,
        'source_id' => $source->id,
        'status' => 'active',
        'watchlist_type' => 'high',
    ]);

    ExtractedEmail::factory()->create([
        'user_id' => $user->id,
        'source_id' => $source->id,
        'sent_at' => now()->subMinutes(10),
        'read_at' => null,
    ]);

    $watchlist = app(WatchlistService::class);
    $datasetBuilder = app(FeedDataBuilder::class);
    $updateService = app(UpdateService::class);

    $initialItems = $watchlist->getItems($user->id);
    expect($initialItems[0]['read_at'])->toBeNull();

    $dataset = $datasetBuilder->build($user);
    expect($dataset->global->unreadCount)->toBe(1);
    PulseInsightsCache::remember($user->id, fn () => collect(['stale-insight']));

    $updated = $updateService->markAllAsRead($user->id);
    expect($updated)->toBe(1);

    $refreshedItems = $watchlist->getItems($user->id);
    expect($refreshedItems[0]['read_at'])->not->toBeNull();

    $refreshedDataset = $datasetBuilder->build($user);
    expect($refreshedDataset->global->unreadCount)->toBe(0)
        ->and(PulseInsightsCache::remember($user->id, fn () => collect(['fresh-insight']))->all())->toBe(['fresh-insight']);

    // Second call updates 0 rows -> WatchlistCache still holds $refreshedItems (not recomputed)
    expect($updateService->markAllAsRead($user->id))->toBe(0)
        ->and(WatchlistCache::remember($user->id, fn () => ['recomputed']))->toBe($refreshedItems);
});

it('invalidates Watchlist and Pulse caches when HandlesUpdateNavigation marks an email read', function () {
    $user = User::factory()->create();
    $source = Source::factory()->create();
    $email = ExtractedEmail::factory()->create([
        'user_id' => $user->id,
        'source_id' => $source->id,
        'read_at' => null,
        'engaged_at' => null,
    ]);

    WatchlistCache::remember($user->id, fn () => ['stale-watchlist']);
    PulseDatasetCache::remember($user->id, fn () => 'stale-dataset');

    $reader = new class
    {
        use HandlesUpdateNavigation;

        public function dispatch(string $event, ...$params): void {}

        public function dispatchItemsRead(array $ids, array $data = []): void {}

        public function mark(ExtractedEmail $email): void
        {
            $this->processUpdateRead($email);
        }
    };

    $reader->mark($email);

    expect(WatchlistCache::remember($user->id, fn () => ['fresh-watchlist']))->toBe(['fresh-watchlist'])
        ->and(PulseDatasetCache::remember($user->id, fn () => 'fresh-dataset'))->toBe('fresh-dataset');
});

it('invalidates Watchlist and Pulse caches on RssDeleteService, BulkActionService, PermanentDeleteTrashJob, UpdateService::emptyTrash, and CleanupTrashCommand', function () {
    $user = User::factory()->create();
    $source = Source::factory()->create(['source_type' => SourceType::Rss]);
    UserSourceSetting::factory()->create([
        'user_id' => $user->id,
        'source_id' => $source->id,
        'status' => 'active',
        'watchlist_type' => 'high',
    ]);

    $email1 = ExtractedEmail::factory()->create([
        'user_id' => $user->id,
        'source_id' => $source->id,
        'sent_at' => now()->subMinutes(5),
        'read_at' => null,
    ]);
    ExtractedEmail::factory()->create([
        'user_id' => $user->id,
        'source_id' => $source->id,
        'sent_at' => now()->subMinutes(5),
        'read_at' => null,
    ]);

    // 1. BulkActionService partial delete
    $this->actingAs($user);
    WatchlistCache::remember($user->id, fn () => ['stale-1']);
    PulseDatasetCache::remember($user->id, fn () => 'stale-dataset-1');
    app(BulkActionService::class)->process('updates', 'delete', [$email1->id]);
    expect(WatchlistCache::remember($user->id, fn () => ['fresh-1']))->toBe(['fresh-1'])
        ->and(PulseDatasetCache::remember($user->id, fn () => 'fresh-dataset-1'))->toBe('fresh-dataset-1');

    // 2. BulkActionService global delete
    Cache::flush();
    WatchlistCache::remember($user->id, fn () => ['stale-2']);
    app(BulkActionService::class)->process('updates', 'delete', [], 'global');
    expect(WatchlistCache::remember($user->id, fn () => ['fresh-2']))->toBe(['fresh-2']);

    // 3. PermanentDeleteTrashJob
    Cache::flush();
    ExtractedEmail::withTrashed()->where('id', $email1->id)->update(['deleted_at' => now()->subDays(30)]);
    $user->update(['retention_settings' => ['trash_keep' => 14]]);
    WatchlistCache::remember($user->id, fn () => ['stale-3']);
    (new PermanentDeleteTrashJob($user->fresh()))->handle();
    expect(WatchlistCache::remember($user->id, fn () => ['fresh-3']))->toBe(['fresh-3']);

    // 4. UpdateService::emptyTrash
    Cache::flush();
    WatchlistCache::remember($user->id, fn () => ['stale-4']);
    expect(app(UpdateService::class)->emptyTrash($user->id))->toBeGreaterThan(0)
        ->and(WatchlistCache::remember($user->id, fn () => ['fresh-4']))->toBe(['fresh-4']);

    // 5. CleanupTrashCommand
    Cache::flush();
    ExtractedEmail::factory()->create([
        'user_id' => $user->id,
        'source_id' => $source->id,
        'deleted_at' => now()->subDays(30),
    ]);
    WatchlistCache::remember($user->id, fn () => ['stale-5']);
    $this->artisan('trash:cleanup')->assertSuccessful();
    expect(WatchlistCache::remember($user->id, fn () => ['fresh-5']))->toBe(['fresh-5']);

    // 6. RssDeleteService (real service, no Event::fake) — distinguishes UpdatesDeleted by email count
    config([
        'user-caches.caches' => array_merge(
            config('user-caches.caches', []),
            [FakeUpdatesDeletedUserCache::class]
        ),
    ]);

    ExtractedEmail::factory()->create([
        'user_id' => $user->id,
        'source_id' => $source->id,
        'sent_at' => now()->subMinutes(5),
        'read_at' => null,
    ]);
    Cache::flush();
    FakeUpdatesDeletedUserCache::reset();
    WatchlistCache::remember($user->id, fn () => ['stale-6']);
    PulseInsightsCache::remember($user->id, fn () => collect(['stale-6']));
    FakeUpdatesDeletedUserCache::remember($user->id, fn () => 'stale-deleted-6');

    expect(app(RssDeleteService::class)->delete($user, $source->id))->toBeTrue();
    expect(WatchlistCache::remember($user->id, fn () => ['fresh-6']))->toBe(['fresh-6'])
        ->and(PulseInsightsCache::remember($user->id, fn () => collect(['fresh-6']))->all())->toBe(['fresh-6'])
        ->and(FakeUpdatesDeletedUserCache::$invalidateCalls)->toBe(1)
        ->and(FakeUpdatesDeletedUserCache::remember($user->id, fn () => 'fresh-deleted-6'))->toBe('fresh-deleted-6');

    // RSS source without emails -> SourcesChanged invalidates Watchlist, UpdatesDeleted is NOT dispatched
    $emptyRssSource = Source::factory()->create(['source_type' => SourceType::Rss]);
    UserSourceSetting::factory()->create([
        'user_id' => $user->id,
        'source_id' => $emptyRssSource->id,
        'status' => 'active',
        'watchlist_type' => 'high',
    ]);
    Cache::flush();
    FakeUpdatesDeletedUserCache::reset();
    WatchlistCache::remember($user->id, fn () => ['stale-empty-rss']);
    FakeUpdatesDeletedUserCache::remember($user->id, fn () => 'cached-empty-rss');

    expect(app(RssDeleteService::class)->delete($user, $emptyRssSource->id))->toBeTrue();
    expect(WatchlistCache::remember($user->id, fn () => ['fresh-empty-rss']))->toBe(['fresh-empty-rss'])
        ->and(FakeUpdatesDeletedUserCache::$invalidateCalls)->toBe(0)
        ->and(FakeUpdatesDeletedUserCache::remember($user->id, fn () => 'recomputed-empty-rss'))->toBe('cached-empty-rss');
});

it('invalidates Pulse caches on CleanupUserEmailsJob auto-read and dispatches UpdatesDeleted on retention deletions', function () {
    // Within 30-day trial window so auto_read is entitled
    $user = User::factory()->create([
        'created_at' => now()->subDays(5),
        'retention_settings' => [
            'auto_read' => 2,
            'updates' => 0,
            'read' => 0,
            'saved' => 0,
        ],
    ]);

    ExtractedEmail::factory()->create([
        'user_id' => $user->id,
        'read_at' => null,
        'created_at' => now()->subDays(3),
    ]);

    PulseDatasetCache::remember($user->id, fn () => 'stale-dataset');
    PulseInsightsCache::remember($user->id, fn () => collect(['stale-insight']));

    (new CleanupUserEmailsJob($user))->handle();

    expect(PulseDatasetCache::remember($user->id, fn () => 'fresh-dataset'))->toBe('fresh-dataset')
        ->and(PulseInsightsCache::remember($user->id, fn () => collect(['fresh-insight']))->all())->toBe(['fresh-insight']);

    // Deletion branch (retention > 0) -> UpdatesDeleted
    config([
        'user-caches.caches' => array_merge(
            config('user-caches.caches', []),
            [FakeUpdatesDeletedUserCache::class]
        ),
    ]);

    $deleteUser = User::factory()->create([
        'created_at' => now()->subDays(40),
        'retention_settings' => [
            'auto_read' => 0,
            'updates' => 7,
            'read' => 0,
            'saved' => 0,
        ],
    ]);

    ExtractedEmail::factory()->create([
        'user_id' => $deleteUser->id,
        'read_at' => null,
        'saved_at' => null,
        'created_at' => now()->subDays(10),
    ]);

    Cache::flush();
    FakeUpdatesDeletedUserCache::reset();
    WatchlistCache::remember($deleteUser->id, fn () => ['stale-cleanup']);
    FakeUpdatesDeletedUserCache::remember($deleteUser->id, fn () => 'stale-deleted-cleanup');

    (new CleanupUserEmailsJob($deleteUser))->handle();

    expect(WatchlistCache::remember($deleteUser->id, fn () => ['fresh-cleanup']))->toBe(['fresh-cleanup'])
        ->and(FakeUpdatesDeletedUserCache::$invalidateCalls)->toBe(1)
        ->and(FakeUpdatesDeletedUserCache::remember($deleteUser->id, fn () => 'fresh-deleted-cleanup'))->toBe('fresh-deleted-cleanup');
});

it('invalidates Watchlist and Pulse caches on FinalizeOnboardingJob via UpdatesIngested', function () {
    $user = User::factory()->create();
    Integration::create([
        'user_id' => $user->id,
        'provider' => 'gmail',
        'status' => 'connected',
        'phase' => 'processing',
    ]);

    WatchlistCache::remember($user->id, fn () => ['stale-onboarding']);
    PulseDatasetCache::remember($user->id, fn () => 'stale-onboarding-dataset');

    (new FinalizeOnboardingJob($user->id))->handle();

    expect(WatchlistCache::remember($user->id, fn () => ['fresh-onboarding']))->toBe(['fresh-onboarding'])
        ->and(PulseDatasetCache::remember($user->id, fn () => 'fresh-onboarding-dataset'))->toBe('fresh-onboarding-dataset');
});

it('dispatches UpdatesDeleted and SourcesChanged from RemoveYouTubeSources', function () {
    config([
        'user-caches.caches' => array_merge(
            config('user-caches.caches', []),
            [FakeUpdatesDeletedUserCache::class, FakeGroupUserCache::class]
        ),
    ]);

    $user = User::factory()->create();
    $youtubeSource = Source::factory()->create([
        'origin' => SourceOrigin::YouTube,
        'source_type' => SourceType::Rss,
    ]);
    UserSourceSetting::factory()->create([
        'user_id' => $user->id,
        'source_id' => $youtubeSource->id,
        'status' => 'active',
    ]);
    ExtractedEmail::factory()->create([
        'user_id' => $user->id,
        'source_id' => $youtubeSource->id,
    ]);

    FakeUpdatesDeletedUserCache::remember($user->id, fn () => 'stale-yt-deleted');
    FakeGroupUserCache::remember($user->id, fn () => 'stale-yt-sources', 'list');

    (new RemoveYouTubeSources($user->id))->handle(
        app(NotificationService::class),
        app(SourceService::class),
        app(UserSourceSettingService::class),
    );

    expect(FakeUpdatesDeletedUserCache::$invalidateCalls)->toBe(1)
        ->and(FakeUpdatesDeletedUserCache::remember($user->id, fn () => 'fresh-yt-deleted'))->toBe('fresh-yt-deleted')
        ->and(FakeGroupUserCache::$invalidateCalls)->toBe(1)
        ->and(FakeGroupUserCache::remember($user->id, fn () => 'fresh-yt-sources', 'list'))->toBe('fresh-yt-sources');
});

it('dispatches SourceSettingsChanged from UserSourceSettingService::clearUserCache', function () {
    config([
        'user-caches.caches' => [FakeSourceSettingsUserCache::class],
    ]);

    $user = User::factory()->create();
    $source = Source::factory()->create();

    FakeSourceSettingsUserCache::remember($user->id, fn () => 'stale-settings');

    app(UserSourceSettingService::class)->clearUserCache($user->id, $source->id);

    expect(FakeSourceSettingsUserCache::$invalidateCalls)->toBe(1)
        ->and(FakeSourceSettingsUserCache::remember($user->id, fn () => 'fresh-settings'))->toBe('fresh-settings');
});
