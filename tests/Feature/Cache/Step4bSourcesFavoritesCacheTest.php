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
use App\Services\Tagging\TaggingVocabulary;
use App\Services\UpdateService;
use App\Services\UserSourceSettingService;
use App\Traits\HandlesUpdateNavigation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Event;

uses(RefreshDatabase::class);

beforeEach(function () {
    Cache::flush();
});

function createUserWithTaggedFavoriteSource(): array
{
    $topic = app(TaggingVocabulary::class)->topicKeys()[0] ?? 'tech';
    $user = User::factory()->create([
        'preferences' => ['auto_tagging' => true],
    ]);
    $source = Source::factory()->create([
        'topic' => $topic,
    ]);

    UserSourceSetting::factory()->create([
        'user_id' => $user->id,
        'source_id' => $source->id,
        'status' => 'active',
        'is_favorite' => true,
    ]);

    ExtractedEmail::factory()->create([
        'user_id' => $user->id,
        'source_id' => $source->id,
        'sent_at' => now()->subHour(),
        'read_at' => null,
    ]);

    return [$user, $source, $topic];
}

it('recomputes paginated sources, favorites, and active tags after UpdatesIngested', function () {
    [$user, $source] = createUserWithTaggedFavoriteSource();

    $sourceService = app(SourceService::class);
    $updateService = app(UpdateService::class);

    expect($sourceService->getUserSourcesWithPagination($user->id)->first()->unread_emails_count)->toBe(1)
        ->and($sourceService->getUserFavoritesWithCounts($user->id)->first()->unread_emails_count)->toBe(1)
        ->and($updateService->activeTagsForUser($user)[0]['unread'])->toBe(1);

    ExtractedEmail::factory()->create([
        'user_id' => $user->id,
        'source_id' => $source->id,
        'sent_at' => now()->subMinutes(5),
        'read_at' => null,
    ]);

    UpdatesIngested::dispatch($user->id, [$source->id]);

    expect($sourceService->getUserSourcesWithPagination($user->id)->first()->unread_emails_count)->toBe(2)
        ->and($sourceService->getUserFavoritesWithCounts($user->id)->first()->unread_emails_count)->toBe(2)
        ->and($updateService->activeTagsForUser($user)[0]['unread'])->toBe(2);
});

it('recomputes paginated sources, favorites, and active tags on cache invalidation events', function (callable $dispatchEvent) {
    [$user, $source] = createUserWithTaggedFavoriteSource();

    $sourceService = app(SourceService::class);
    $updateService = app(UpdateService::class);

    expect($sourceService->getUserSourcesWithPagination($user->id)->first()->unread_emails_count)->toBe(1)
        ->and($sourceService->getUserFavoritesWithCounts($user->id)->first()->unread_emails_count)->toBe(1)
        ->and($updateService->activeTagsForUser($user)[0]['unread'])->toBe(1);

    ExtractedEmail::factory()->create([
        'user_id' => $user->id,
        'source_id' => $source->id,
        'sent_at' => now()->subMinutes(5),
        'read_at' => null,
    ]);

    $dispatchEvent($user->id, $source->id);

    expect($sourceService->getUserSourcesWithPagination($user->id)->first()->unread_emails_count)->toBe(2)
        ->and($sourceService->getUserFavoritesWithCounts($user->id)->first()->unread_emails_count)->toBe(2)
        ->and($updateService->activeTagsForUser($user)[0]['unread'])->toBe(2);
})->with([
    'UpdatesRead' => [fn (int $userId) => UpdatesRead::dispatch($userId, 'all')],
    'UpdatesDeleted' => [fn (int $userId) => UpdatesDeleted::dispatch($userId)],
    'SourcesChanged' => [fn (int $userId) => SourcesChanged::dispatch($userId)],
    'SourceSettingsChanged' => [fn (int $userId, int $sourceId) => SourceSettingsChanged::dispatch($userId, $sourceId)],
]);

it('recomputes favorites on UserSourceSettingService::markViewed without clearing the Spotlight feed snapshot', function () {
    [$user, $source] = createUserWithTaggedFavoriteSource();

    $sourceService = app(SourceService::class);
    $settingService = app(UserSourceSettingService::class);

    FeedSnapshotCache::put($user->id, ['items' => [['id' => 1]], 'generated_at' => now()->toIso8601String()], 'spotlight');

    $initial = $sourceService->getUserFavoritesWithCounts($user->id);
    expect($initial->first()->userSettings->first()->last_viewed_at)->toBeNull();

    $settingService->markViewed($user->id, $source->id);

    $refreshed = $sourceService->getUserFavoritesWithCounts($user->id);
    expect($refreshed->first()->userSettings->first()->last_viewed_at)->not->toBeNull()
        ->and(FeedSnapshotCache::get($user->id, 'spotlight'))->not->toBeNull();
});

it('dispatches UpdatesRead engaged when engaging an already-read email', function () {
    $user = User::factory()->create();
    $source = Source::factory()->create();
    UserSourceSetting::factory()->create([
        'user_id' => $user->id,
        'source_id' => $source->id,
        'status' => 'active',
    ]);

    $email = ExtractedEmail::factory()->create([
        'user_id' => $user->id,
        'source_id' => $source->id,
        'read_at' => now()->subMinute(),
        'engaged_at' => null,
    ]);

    $reader = new class
    {
        use HandlesUpdateNavigation;

        public function dispatch(string $event, ...$params): void {}

        public function dispatchItemsRead(array $ids, array $data = []): void {}

        public function open(ExtractedEmail $email): void
        {
            $this->processUpdateRead($email);
        }
    };

    Event::fake([UpdatesRead::class]);
    $reader->open($email);

    Event::assertDispatched(UpdatesRead::class, fn (UpdatesRead $e) => $e->userId === $user->id && $e->scope === 'engaged');
});

it('refreshes source list without clearing the Spotlight feed snapshot when engaging an already-read email', function () {
    $user = User::factory()->create();
    $source = Source::factory()->create();
    UserSourceSetting::factory()->create([
        'user_id' => $user->id,
        'source_id' => $source->id,
        'status' => 'active',
    ]);

    $email = ExtractedEmail::factory()->create([
        'user_id' => $user->id,
        'source_id' => $source->id,
        'read_at' => now()->subMinute(),
        'engaged_at' => null,
    ]);

    $reader = new class
    {
        use HandlesUpdateNavigation;

        public function dispatch(string $event, ...$params): void {}

        public function dispatchItemsRead(array $ids, array $data = []): void {}

        public function open(ExtractedEmail $email): void
        {
            $this->processUpdateRead($email);
        }
    };

    $sourceService = app(SourceService::class);
    FeedSnapshotCache::put($user->id, ['items' => [['id' => 99]], 'generated_at' => now()->toIso8601String()], 'spotlight');

    expect($sourceService->getUserSourcesWithPagination($user->id)->first()->unread_emails_count)->toBe(0);

    // Insert an unread email to detect whether paginated sources cache was invalidated
    ExtractedEmail::factory()->create([
        'user_id' => $user->id,
        'source_id' => $source->id,
        'read_at' => null,
        'sent_at' => now(),
    ]);

    $reader->open($email);

    expect($sourceService->getUserSourcesWithPagination($user->id)->first()->unread_emails_count)->toBe(1)
        ->and(FeedSnapshotCache::get($user->id, 'spotlight'))->not->toBeNull();
});

it('preserves fresh reads for getUserFavoritesWithCounts(useCache: false) and UserSourceSettingService toggles', function () {
    [$user, $source] = createUserWithTaggedFavoriteSource();

    $sourceService = app(SourceService::class);
    $settingService = app(UserSourceSettingService::class);

    // Prime favorites cache
    expect($sourceService->getUserFavoritesWithCounts($user->id))->toHaveCount(1);

    // Add a second unread email without dispatching events, then bypass cache
    ExtractedEmail::factory()->create([
        'user_id' => $user->id,
        'source_id' => $source->id,
        'sent_at' => now()->subMinutes(2),
        'read_at' => null,
    ]);

    expect($sourceService->getUserFavoritesWithCounts($user->id, useCache: false)->first()->unread_emails_count)->toBe(2);

    // Toggle favorite off -> favorites list reflects change immediately
    $settingService->toggleFavorite($user->id, $source->id);
    expect($sourceService->getUserFavoritesWithCounts($user->id))->toHaveCount(0);

    // Toggle favorite back on -> favorites list reflects change immediately
    $settingService->toggleFavorite($user->id, $source->id);
    expect($sourceService->getUserFavoritesWithCounts($user->id))->toHaveCount(1);
});

it('caches getUserSourcesWithPagination separately per page, status, and tag suffix', function () {
    $topics = app(TaggingVocabulary::class)->topicKeys();
    $topicA = $topics[0] ?? 'tech';
    $topicB = $topics[1] ?? 'science';

    $user = User::factory()->create([
        'preferences' => ['auto_tagging' => true],
    ]);

    $sourceActiveA = Source::factory()->create(['source_name' => 'Active A', 'topic' => $topicA]);
    $sourceDisabledB = Source::factory()->create(['source_name' => 'Disabled B', 'topic' => $topicB]);

    UserSourceSetting::factory()->create([
        'user_id' => $user->id,
        'source_id' => $sourceActiveA->id,
        'status' => 'active',
    ]);
    UserSourceSetting::factory()->create([
        'user_id' => $user->id,
        'source_id' => $sourceDisabledB->id,
        'status' => 'disabled',
    ]);

    ExtractedEmail::factory()->create([
        'user_id' => $user->id,
        'source_id' => $sourceActiveA->id,
        'sent_at' => now()->subMinute(),
    ]);
    ExtractedEmail::factory()->create([
        'user_id' => $user->id,
        'source_id' => $sourceDisabledB->id,
        'sent_at' => now()->subMinutes(2),
    ]);

    $sourceService = app(SourceService::class);

    $page1 = $sourceService->getUserSourcesWithPagination($user->id, page: 1, perPage: 1);
    $page2 = $sourceService->getUserSourcesWithPagination($user->id, page: 2, perPage: 1);

    expect($page1->first()->id)->toBe($sourceActiveA->id)
        ->and($page2->first()->id)->toBe($sourceDisabledB->id);

    $activeOnly = $sourceService->getUserSourcesWithPagination($user->id, page: 1, perPage: 10, status: 'active');
    $disabledOnly = $sourceService->getUserSourcesWithPagination($user->id, page: 1, perPage: 10, status: 'disabled');

    expect($activeOnly->pluck('id')->all())->toBe([$sourceActiveA->id])
        ->and($disabledOnly->pluck('id')->all())->toBe([$sourceDisabledB->id]);

    $tagA = $sourceService->getUserSourcesWithPagination($user->id, page: 1, perPage: 10, tag: $topicA);
    $tagB = $sourceService->getUserSourcesWithPagination($user->id, page: 1, perPage: 10, tag: $topicB);

    expect($tagA->pluck('id')->all())->toBe([$sourceActiveA->id])
        ->and($tagB->pluck('id')->all())->toBe([$sourceDisabledB->id]);
});
