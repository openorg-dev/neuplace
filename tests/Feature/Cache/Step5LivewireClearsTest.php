<?php

declare(strict_types=1);

use App\Cache\FeedSnapshotCache;
use App\Cache\PulseDatasetCache;
use App\Cache\PulseInsightsCache;
use App\Cache\SourceListCache;
use App\Cache\SourceSpotlightCache;
use App\Cache\WatchlistCache;
use App\Domain\Updates\WatchlistService;
use App\Jobs\FetchFeedMetadataJob;
use App\Jobs\ProcessSyncGmail;
use App\Livewire\GlobalMarkReadHandler;
use App\Livewire\Pulse\PulseCard;
use App\Livewire\Sources\Modals\Add;
use App\Livewire\Sources\ViewerList;
use App\Livewire\UserUpdates;
use App\Models\ExtractedEmail;
use App\Models\Integration;
use App\Models\Source;
use App\Models\User;
use App\Models\UserSourceSetting;
use App\Services\EmailExtractionService;
use App\Services\RssExtractionService;
use App\Services\SourceService;
use App\Services\SourceSpotlightService;
use App\Traits\HandlesUpdateNavigation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function () {
    Cache::flush();

    $pdo = DB::connection()->getPdo();
    if (method_exists($pdo, 'sqliteCreateFunction')) {
        $pdo->sqliteCreateFunction('regexp', fn (string $pattern, ?string $value): int => preg_match('/'.$pattern.'/i', (string) $value) ? 1 : 0, 2);
        $pdo->sqliteCreateFunction('HOUR', fn (?string $dt): int => $dt ? (int) date('G', strtotime($dt)) : 0, 1);
        $pdo->sqliteCreateFunction('FLOOR', fn (float|int|null $n): int => (int) floor((float) $n), 1);
    }
});

it('recomputes caches on BaseUpdates::markAllAsRead for updates, source, watchlist, and favorites branches', function (string $branch) {
    $user = User::factory()->create();
    $this->actingAs($user);

    $source = Source::factory()->create();
    UserSourceSetting::factory()->create([
        'user_id' => $user->id,
        'source_id' => $source->id,
        'status' => 'active',
        'is_favorite' => $branch === 'favorites',
        'watchlist_type' => $branch === 'watchlist' ? 'high' : null,
    ]);

    ExtractedEmail::factory()->create([
        'user_id' => $user->id,
        'source_id' => $source->id,
        'sent_at' => now()->subMinutes(5),
        'read_at' => null,
    ]);

    $watchlist = app(WatchlistService::class);
    $sourceService = app(SourceService::class);
    $sourceSpotlight = app(SourceSpotlightService::class);

    // Prime caches before marking read
    FeedSnapshotCache::put($user->id, ['items' => [['id' => 1]], 'generated_at' => now()->toIso8601String()], 'spotlight');
    if ($branch === 'watchlist') {
        expect($watchlist->getItems($user->id))->toHaveCount(1);
    } else {
        $watchlist->getItems($user->id);
        WatchlistCache::put($user->id, [['id' => 'stale']]);
    }
    expect($sourceService->getUserSourcesWithPagination($user->id)->first()->unread_emails_count)->toBe(1);
    $sourceSpotlight->getForUser($user->id, 5);

    $component = Livewire::test(ViewerList::class, ['sourceId' => $source->id]);
    if ($branch !== 'source') {
        $component->set('sourceId', null)
            ->set('config.collectionItemType', $branch);
    }
    $component->call('markAllAsRead');

    expect($sourceService->getUserSourcesWithPagination($user->id)->first()->unread_emails_count)->toBe(0);

    if ($branch === 'watchlist') {
        expect($watchlist->getItems($user->id)[0]['read_at'])->not->toBeNull();
    } else {
        expect(WatchlistCache::get($user->id))->toBeNull();
    }

    expect(FeedSnapshotCache::get($user->id, 'spotlight'))->not->toBeNull();

    // SourceSpotlightCache is cleared on every branch: a new active source appears.
    $source2 = Source::factory()->create();
    UserSourceSetting::factory()->create([
        'user_id' => $user->id,
        'source_id' => $source2->id,
        'status' => 'active',
    ]);
    ExtractedEmail::factory()->create([
        'user_id' => $user->id,
        'source_id' => $source2->id,
        'sent_at' => now()->subMinute(),
        'read_at' => null,
    ]);
    expect($sourceSpotlight->getForUser($user->id, 5)['sources']->pluck('id')->all())->toContain($source2->id);
})->with([
    'updates' => ['updates'],
    'source' => ['source'],
    'watchlist' => ['watchlist'],
    'favorites' => ['favorites'],
]);

it('recomputes caches on GlobalMarkReadHandler::markAsRead', function () {
    $user = User::factory()->create();
    $this->actingAs($user);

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
        'sent_at' => now()->subMinutes(5),
        'read_at' => null,
    ]);

    $watchlist = app(WatchlistService::class);
    $sourceService = app(SourceService::class);
    $sourceSpotlight = app(SourceSpotlightService::class);

    FeedSnapshotCache::put($user->id, ['items' => [['id' => 1]], 'generated_at' => now()->toIso8601String()], 'spotlight');
    expect($watchlist->getItems($user->id)[0]['read_at'])->toBeNull()
        ->and($sourceService->getUserSourcesWithPagination($user->id)->first()->unread_emails_count)->toBe(1);
    $sourceSpotlight->getForUser($user->id, 5);

    Livewire::test(GlobalMarkReadHandler::class)->call('markAsRead', $source->id);

    expect(FeedSnapshotCache::get($user->id, 'spotlight'))->not->toBeNull()
        ->and($watchlist->getItems($user->id)[0]['read_at'])->not->toBeNull()
        ->and($sourceService->getUserSourcesWithPagination($user->id)->first()->unread_emails_count)->toBe(0);

    $source2 = Source::factory()->create();
    UserSourceSetting::factory()->create(['user_id' => $user->id, 'source_id' => $source2->id, 'status' => 'active']);
    ExtractedEmail::factory()->create(['user_id' => $user->id, 'source_id' => $source2->id, 'sent_at' => now(), 'read_at' => null]);
    expect($sourceSpotlight->getForUser($user->id, 5)['sources']->pluck('id')->all())->toContain($source2->id);
});

it('does not clear caches when markAllAsRead or GlobalMarkReadHandler finds zero unread emails (V1)', function () {
    $user = User::factory()->create();
    $this->actingAs($user);

    $source = Source::factory()->create();
    UserSourceSetting::factory()->create([
        'user_id' => $user->id,
        'source_id' => $source->id,
        'status' => 'active',
    ]);

    $snapshot = ['items' => [['id' => 1]], 'generated_at' => now()->toIso8601String()];
    FeedSnapshotCache::put($user->id, $snapshot, 'spotlight');
    WatchlistCache::put($user->id, [['id' => 'kept']]);
    SourceListCache::put($user->id, 'kept', '1:20:all:none:any');
    SourceSpotlightCache::put($user->id, 'kept', 'limit:5:'.now()->format('YmdH'));

    Livewire::test(ViewerList::class, ['sourceId' => $source->id])
        ->set('sourceId', null)
        ->set('config.collectionItemType', 'updates')
        ->call('markAllAsRead');

    Livewire::test(GlobalMarkReadHandler::class)->call('markAsRead', $source->id);

    expect(FeedSnapshotCache::get($user->id, 'spotlight'))->toBe($snapshot)
        ->and(WatchlistCache::get($user->id))->toBe([['id' => 'kept']])
        ->and(SourceListCache::get($user->id, '1:20:all:none:any'))->toBe('kept')
        ->and(SourceSpotlightCache::get($user->id, 'limit:5:'.now()->format('YmdH')))->toBe('kept');
});

it('keeps Watchlist fresh after ProcessSyncGmail and UserUpdates::handleSyncCompleted', function () {
    $user = User::factory()->create();
    $this->actingAs($user);

    Integration::create([
        'user_id' => $user->id,
        'provider' => 'gmail',
        'status' => 'connected',
        'phase' => 'done',
    ]);

    $source = Source::factory()->create();
    UserSourceSetting::factory()->create([
        'user_id' => $user->id,
        'source_id' => $source->id,
        'status' => 'active',
        'watchlist_type' => 'high',
    ]);

    $watchlist = app(WatchlistService::class);
    expect($watchlist->getItems($user->id))->toBe([]);

    $extractionMock = Mockery::mock(EmailExtractionService::class);
    $extractionMock->shouldReceive('extractEmailsForUser')
        ->once()
        ->andReturnUsing(function () use ($user, $source) {
            ExtractedEmail::factory()->create([
                'user_id' => $user->id,
                'source_id' => $source->id,
                'subject' => 'Synced via Gmail',
                'sent_at' => now()->subMinute(),
                'read_at' => null,
            ]);

            return ['processed' => 1, 'affected_sources' => [$source->id]];
        });

    (new ProcessSyncGmail($user->id))->handle($extractionMock);

    Livewire::test(UserUpdates::class)
        ->call('handleSyncCompleted', $user->id, ['new_updates' => 1], [$source->id]);

    $items = $watchlist->getItems($user->id);
    expect($items)->toHaveCount(1)
        ->and($items[0]['subject'])->toBe('Synced via Gmail');
});

it('invalidates Pulse caches on PulseCard::dismiss', function () {
    $user = User::factory()->create();
    $this->actingAs($user);

    PulseDatasetCache::put($user->id, 'stale-dataset');
    PulseInsightsCache::put($user->id, collect(['stale-insight']));

    Livewire::test(PulseCard::class, [
        'insight' => [
            'key' => 'test_insight_key',
            'score' => 0.9,
            'title' => 'Test Insight',
        ],
    ])->call('dismiss');

    expect(PulseDatasetCache::get($user->id))->toBeNull()
        ->and(PulseInsightsCache::get($user->id))->toBeNull();
});

it('recomputes SourceListCache after Add::addRssSource', function () {
    Bus::fake([FetchFeedMetadataJob::class]);
    $user = User::factory()->create();
    $this->actingAs($user);

    $sourceService = app(SourceService::class);
    expect($sourceService->getUserSourcesWithPagination($user->id)->total())->toBe(0);

    $rssMock = Mockery::mock(RssExtractionService::class);
    $rssMock->shouldReceive('normalizeUrl')->andReturnUsing(fn (string $url) => $url);
    $rssMock->shouldReceive('getMetadataByUrl')->andReturn([
        'title' => 'Added Feed',
        'site_url' => 'https://example.com',
        'description' => 'Feed desc',
    ]);
    app()->instance(RssExtractionService::class, $rssMock);

    Livewire::test(Add::class)
        ->set('newRssUrl', 'https://example.com/feed.xml')
        ->call('addRssSource')
        ->assertHasNoErrors();

    expect($sourceService->getUserSourcesWithPagination($user->id)->total())->toBe(1);
});

it('recomputes SourceListCache on HandlesUpdateNavigation::processUpdateRead engagement', function () {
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

    $sourceService = app(SourceService::class);
    expect($sourceService->getUserSourcesWithPagination($user->id)->first()->unread_emails_count)->toBe(0);

    ExtractedEmail::factory()->create([
        'user_id' => $user->id,
        'source_id' => $source->id,
        'read_at' => null,
        'sent_at' => now(),
    ]);

    $reader = new class($sourceService)
    {
        use HandlesUpdateNavigation;

        public function __construct(public SourceService $sourceService) {}

        public function dispatch(string $event, ...$params): void {}

        public function dispatchItemsRead(array $ids, array $data = []): void {}

        public function open(ExtractedEmail $email): void
        {
            $this->processUpdateRead($email);
        }
    };

    $reader->open($email);

    expect($sourceService->getUserSourcesWithPagination($user->id)->first()->unread_emails_count)->toBe(1);
});
