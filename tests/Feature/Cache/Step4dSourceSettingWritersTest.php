<?php

declare(strict_types=1);

use App\Cache\FeedSnapshotCache;
use App\Enums\SourceType;
use App\Events\Cache\SourcesChanged;
use App\Events\Cache\SourceSettingsChanged;
use App\Exceptions\ExternalServiceException;
use App\Jobs\ClassifySourceJob;
use App\Jobs\FetchFeedMetadataJob;
use App\Jobs\ProcessSourceMetaJob;
use App\Jobs\ProcessYouTubeImport;
use App\Jobs\SyncRssFeedsJob;
use App\Jobs\SyncUserYouTubeSubscriptionsJob;
use App\Livewire\Sources\Modals\Add;
use App\Models\ExtractedEmail;
use App\Models\Source;
use App\Models\User;
use App\Models\UserSourceSetting;
use App\Services\Ai\AiProviderConfig;
use App\Services\Ai\AiSettings;
use App\Services\NotificationService;
use App\Services\RssExtractionService;
use App\Services\SourceService;
use App\Services\Tagging\Contracts\SourceClassifier;
use App\Services\Tagging\DTO\ClassificationInput;
use App\Services\Tagging\DTO\ClassificationResult;
use App\Services\Tagging\NewsletterPlatformPage;
use App\Services\YouTubeService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function () {
    Cache::flush();
});

it('dispatches SourcesChanged once from Add modal on create and restore without SourceSettingsChanged', function () {
    Bus::fake([FetchFeedMetadataJob::class]);
    $user = User::factory()->create();
    $this->actingAs($user);

    $rssMock = Mockery::mock(RssExtractionService::class);
    $rssMock->shouldReceive('normalizeUrl')->andReturnUsing(fn (string $url) => $url);
    $rssMock->shouldReceive('getMetadataByUrl')->andReturn([
        'title' => 'New Feed',
        'site_url' => 'https://example.com',
        'description' => 'Feed desc',
    ]);
    app()->instance(RssExtractionService::class, $rssMock);

    Event::fake([SourcesChanged::class, SourceSettingsChanged::class]);

    Livewire::test(Add::class)
        ->set('newRssUrl', 'https://example.com/feed.xml')
        ->call('addRssSource')
        ->assertHasNoErrors();

    Event::assertDispatchedTimes(SourcesChanged::class, 1);
    Event::assertDispatched(SourcesChanged::class, fn (SourcesChanged $e) => $e->userId === $user->id);
    Event::assertNotDispatched(SourceSettingsChanged::class);

    // Soft-delete the setting and re-add -> update/restore path
    $source = Source::where('feed_url', 'https://example.com/feed.xml')->firstOrFail();
    UserSourceSetting::where('user_id', $user->id)->where('source_id', $source->id)->delete();

    Event::fake([SourcesChanged::class, SourceSettingsChanged::class]);

    Livewire::test(Add::class)
        ->set('newRssUrl', 'https://example.com/feed.xml')
        ->call('addRssSource')
        ->assertHasNoErrors();

    Event::assertDispatchedTimes(SourcesChanged::class, 1);
    Event::assertNotDispatched(SourceSettingsChanged::class);
});

it('dispatches SourcesChanged once from SourceService::updateSourceMeta when rows are affected', function () {
    $user = User::factory()->create();
    $source = Source::factory()->create();
    UserSourceSetting::factory()->create([
        'user_id' => $user->id,
        'source_id' => $source->id,
        'custom_name' => 'Old Name',
    ]);

    Event::fake([SourcesChanged::class, SourceSettingsChanged::class]);

    $result = app(SourceService::class)->updateSourceMeta($user->id, $source->id, name: 'Updated Name');

    expect($result)->toBeTrue();
    Event::assertDispatchedTimes(SourcesChanged::class, 1);
    Event::assertDispatched(SourcesChanged::class, fn (SourcesChanged $e) => $e->userId === $user->id);
    Event::assertNotDispatched(SourceSettingsChanged::class);
});

it('dispatches SourcesChanged per changed user from FetchFeedMetadataJob and skips unchanged settings', function () {
    Bus::fake();
    $this->freezeTime();

    $source = Source::factory()->create([
        'feed_url' => 'https://alistapart.com/main/feed',
        'source_name' => 'A List Apart',
        'primary_domain' => 'alistapart.com',
        'description' => 'Existing',
    ]);
    $userChanged = User::factory()->create();
    $userUnchanged = User::factory()->create();

    UserSourceSetting::factory()->create([
        'user_id' => $userChanged->id,
        'source_id' => $source->id,
        'custom_name' => null,
        'custom_domain' => null,
        'updated_at' => now(),
    ]);
    UserSourceSetting::factory()->create([
        'user_id' => $userUnchanged->id,
        'source_id' => $source->id,
        'custom_name' => 'Already Custom',
        'custom_domain' => 'alistapart.com',
        'updated_at' => now(),
    ]);

    $rss = Mockery::mock(RssExtractionService::class);
    $rss->shouldReceive('getMetadata')->andReturn([
        'title' => 'A List Apart',
        'site_url' => 'https://alistapart.com',
        'description' => 'Existing',
    ]);
    $notifications = Mockery::mock(NotificationService::class);
    $notifications->shouldReceive('notify')->andReturnNull();

    Event::fake([SourcesChanged::class, SourceSettingsChanged::class]);

    (new FetchFeedMetadataJob($source))->handle($rss, $notifications);

    Event::assertDispatchedTimes(SourcesChanged::class, 1);
    Event::assertDispatched(SourcesChanged::class, fn (SourcesChanged $e) => $e->userId === $userChanged->id);
    Event::assertNotDispatched(SourceSettingsChanged::class);

    // Second run with same values -> no setting changes -> no event
    Event::fake([SourcesChanged::class, SourceSettingsChanged::class]);
    (new FetchFeedMetadataJob($source->fresh()))->handle($rss, $notifications);

    Event::assertNotDispatched(SourcesChanged::class);
    Event::assertNotDispatched(SourceSettingsChanged::class);
});

it('dispatches SourcesChanged once from ProcessSourceMetaJob when setting is created or changed', function () {
    Bus::fake();
    Http::fake(['*' => Http::response('<html><head><meta name="description" content="Desc"></head></html>', 200)]);

    $user = User::factory()->create();
    $source = Source::factory()->create(['source_name' => 'Example', 'primary_domain' => null]);

    Event::fake([SourcesChanged::class, SourceSettingsChanged::class]);

    $job = new class($user->id, $source->id, 'news@example.com') extends ProcessSourceMetaJob
    {
        protected function resolveDomain(?string $email): ?string
        {
            return 'example.com';
        }
    };

    $job->handle();

    Event::assertDispatchedTimes(SourcesChanged::class, 1);
    Event::assertDispatched(SourcesChanged::class, fn (SourcesChanged $e) => $e->userId === $user->id);
    Event::assertNotDispatched(SourceSettingsChanged::class);
});

it('dispatches SourcesChanged once for multi-channel ProcessYouTubeImport and skips when zero new channels', function () {
    Bus::fake();
    $user = User::factory()->create();

    $youtube = Mockery::mock(YouTubeService::class);
    $youtube->shouldReceive('fetchSubscriptions')->andReturn(collect([
        ['channel_id' => 'UC1111111111111111111111', 'title' => 'Channel One', 'description' => 'One', 'thumbnail_url' => null],
        ['channel_id' => 'UC2222222222222222222222', 'title' => 'Channel Two', 'description' => 'Two', 'thumbnail_url' => null],
    ]));

    Event::fake([SourcesChanged::class, SourceSettingsChanged::class]);

    (new ProcessYouTubeImport($user->id))->handle($youtube);

    Event::assertDispatchedTimes(SourcesChanged::class, 1);
    Event::assertDispatched(SourcesChanged::class, fn (SourcesChanged $e) => $e->userId === $user->id);
    Event::assertNotDispatched(SourceSettingsChanged::class);

    // Re-run with same channels -> 0 new channels -> no event
    Event::fake([SourcesChanged::class, SourceSettingsChanged::class]);
    (new ProcessYouTubeImport($user->id))->handle($youtube);

    Event::assertNotDispatched(SourcesChanged::class);
    Event::assertNotDispatched(SourceSettingsChanged::class);
});

it('dispatches SourcesChanged once for multi-channel SyncUserYouTubeSubscriptionsJob and skips when zero new channels', function () {
    Bus::fake();
    $user = User::factory()->create();

    $youtube = Mockery::mock(YouTubeService::class);
    $youtube->shouldReceive('fetchSubscriptions')->andReturn(collect([
        ['channel_id' => 'UC3333333333333333333333', 'title' => 'Channel Three', 'description' => 'Three', 'thumbnail_url' => null],
        ['channel_id' => 'UC4444444444444444444444', 'title' => 'Channel Four', 'description' => 'Four', 'thumbnail_url' => null],
    ]));

    Event::fake([SourcesChanged::class, SourceSettingsChanged::class]);

    (new SyncUserYouTubeSubscriptionsJob($user->id))->handle($youtube);

    Event::assertDispatchedTimes(SourcesChanged::class, 1);
    Event::assertDispatched(SourcesChanged::class, fn (SourcesChanged $e) => $e->userId === $user->id);
    Event::assertNotDispatched(SourceSettingsChanged::class);

    // Re-run with same channels -> 0 new channels -> no event
    Event::fake([SourcesChanged::class, SourceSettingsChanged::class]);
    (new SyncUserYouTubeSubscriptionsJob($user->id))->handle($youtube);

    Event::assertNotDispatched(SourcesChanged::class);
    Event::assertNotDispatched(SourceSettingsChanged::class);
});

it('dispatches SourcesChanged on SyncRssFeedsJob reactivation and circuit-breaker markSourceInactive', function () {
    // 1. Reactivation
    $source = Source::factory()->create([
        'source_type' => SourceType::Rss,
        'feed_url' => 'https://example.com/reactivate.xml',
    ]);
    $user = User::factory()->create();
    UserSourceSetting::factory()->create([
        'user_id' => $user->id,
        'source_id' => $source->id,
        'status' => 'inactive',
        'created_at' => now()->subWeek(),
    ]);

    $rssMock = Mockery::mock(RssExtractionService::class);
    $rssMock->shouldReceive('fetch')->once()->andReturn(collect([[
        'source_id' => $source->id,
        'source_type' => SourceType::Rss->value,
        'message_id' => 'msg-reactivate-1',
        'subject' => 'Back Online',
        'sender_name' => 'Feed',
        'sender_email' => 'feed@example.com',
        'sent_at' => now()->subMinute(),
    ]]));

    Event::fake([SourcesChanged::class, SourceSettingsChanged::class]);

    (new SyncRssFeedsJob($source))->handle($rssMock);

    Event::assertDispatchedTimes(SourcesChanged::class, 1);
    Event::assertDispatched(SourcesChanged::class, fn (SourcesChanged $e) => $e->userId === $user->id);
    Event::assertNotDispatched(SourceSettingsChanged::class);

    // 2. markSourceInactive via 404s across >= 24h
    $deadSource = Source::factory()->create([
        'source_type' => SourceType::Rss,
        'feed_url' => 'https://example.com/dead.xml',
    ]);
    $userA = User::factory()->create();
    $userB = User::factory()->create();
    UserSourceSetting::factory()->create(['user_id' => $userA->id, 'source_id' => $deadSource->id, 'status' => 'active']);
    UserSourceSetting::factory()->create(['user_id' => $userB->id, 'source_id' => $deadSource->id, 'status' => 'active']);

    $deadRssMock = Mockery::mock(RssExtractionService::class);
    $deadRssMock->shouldReceive('fetch')->andThrow(new ExternalServiceException('Not Found', 404));

    (new SyncRssFeedsJob($deadSource))->handle($deadRssMock);
    $this->travel(25)->hours();

    Event::fake([SourcesChanged::class, SourceSettingsChanged::class]);

    (new SyncRssFeedsJob($deadSource))->handle($deadRssMock);

    Event::assertDispatchedTimes(SourcesChanged::class, 2);
    Event::assertDispatched(SourcesChanged::class, fn (SourcesChanged $e) => $e->userId === $userA->id);
    Event::assertDispatched(SourcesChanged::class, fn (SourcesChanged $e) => $e->userId === $userB->id);
    Event::assertNotDispatched(SourceSettingsChanged::class);
});

it('dispatches SourcesChanged once per active subscriber from ClassifySourceJob', function () {
    $source = Source::factory()->create(['description' => 'Design systems weekly']);
    $userA = User::factory()->create(['preferences' => ['auto_tagging' => true]]);
    $userB = User::factory()->create(['preferences' => ['auto_tagging' => true]]);
    $userDeleted = User::factory()->create(['preferences' => ['auto_tagging' => true]]);

    UserSourceSetting::factory()->create(['user_id' => $userA->id, 'source_id' => $source->id, 'status' => 'active']);
    UserSourceSetting::factory()->create(['user_id' => $userB->id, 'source_id' => $source->id, 'status' => 'active']);
    UserSourceSetting::factory()->create([
        'user_id' => $userDeleted->id,
        'source_id' => $source->id,
        'status' => 'active',
        'deleted_at' => now(),
    ]);

    $classifier = new class implements SourceClassifier
    {
        public function classify(ClassificationInput $input, AiProviderConfig $config): ClassificationResult
        {
            return new ClassificationResult(topic: 'design', purpose: 'company_updates');
        }

        public function identifier(AiProviderConfig $config): string
        {
            return 'fake:'.$config->provider->value;
        }
    };

    $platformPage = new class extends NewsletterPlatformPage
    {
        public function fetchDescription(string $senderEmail): ?string
        {
            return null;
        }
    };

    Event::fake([SourcesChanged::class, SourceSettingsChanged::class]);

    (new ClassifySourceJob($source->id, $userA->id))->handle($classifier, $platformPage, app(AiSettings::class));

    Event::assertDispatchedTimes(SourcesChanged::class, 2);
    Event::assertDispatched(SourcesChanged::class, fn (SourcesChanged $e) => $e->userId === $userA->id);
    Event::assertDispatched(SourcesChanged::class, fn (SourcesChanged $e) => $e->userId === $userB->id);
    Event::assertNotDispatched(SourceSettingsChanged::class);
});

it('recomputes SourceListCache on rename while preserving the Spotlight feed snapshot and pending_count', function () {
    $user = User::factory()->create();
    $source = Source::factory()->create(['source_name' => 'Before Rename']);
    UserSourceSetting::factory()->create([
        'user_id' => $user->id,
        'source_id' => $source->id,
        'status' => 'active',
        'custom_name' => 'Before Rename',
    ]);
    ExtractedEmail::factory()->create([
        'user_id' => $user->id,
        'source_id' => $source->id,
        'sent_at' => now()->subMinute(),
    ]);

    $snapshot = [
        'items' => [['id' => 1]],
        'pending_items' => [['id' => 2]],
        'pending_count' => 1,
        'generated_at' => now()->toIso8601String(),
    ];
    FeedSnapshotCache::put($user->id, $snapshot, 'spotlight');

    $sourceService = app(SourceService::class);
    $initial = $sourceService->getUserSourcesWithPagination($user->id);
    expect($initial->first()->userSettings->first()->custom_name)->toBe('Before Rename');

    $sourceService->updateSourceMeta($user->id, $source->id, name: 'After Rename');

    $refreshed = $sourceService->getUserSourcesWithPagination($user->id);
    expect($refreshed->first()->userSettings->first()->custom_name)->toBe('After Rename')
        ->and(FeedSnapshotCache::get($user->id, 'spotlight'))->toBe($snapshot);
});
