<?php

declare(strict_types=1);

use App\Domain\Updates\DTO\UpdateDTO;
use App\Domain\Updates\UpdateScorer;
use App\Enums\SourceType;
use App\Livewire\GlobalDisableHandler;
use App\Livewire\GlobalFavoriteHandler;
use App\Livewire\GlobalWatchlistHandler;
use App\Livewire\Sources\ViewerList;
use App\Livewire\Topics\TopicList;
use App\Livewire\UserUpdates;
use App\Models\ExtractedEmail;
use App\Models\Source;
use App\Models\User;
use App\Models\UserSourceSetting;
use App\Services\Pulse\DTO\GlobalMetrics;
use App\Services\Pulse\DTO\SourceMetrics;
use App\Services\Pulse\EmailMetricsAggregator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Once;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    DB::statement('PRAGMA ignore_check_constraints = 1;');
    Cache::flush();
    Once::flush();
});

function mockSourceRowMetricsAggregator(int $sourceId, int $unreadCount = 1): void
{
    $mock = Mockery::mock(EmailMetricsAggregator::class);
    $mock->shouldReceive('aggregate')
        ->andReturn([
            'sources' => collect([
                new SourceMetrics(
                    sourceId: $sourceId,
                    totalCount: $unreadCount,
                    readCount: 0,
                    unreadCount: $unreadCount,
                    engagedCount: 0,
                    reminderCount: 0,
                    lastSent: now(),
                    firstSeen: now()->subDays(5),
                    lastBeforeToday: now()->subDays(1),
                    todayCount: $unreadCount,
                    last24hCount: $unreadCount,
                    engagementScore7d: 0,
                    unreadHighValueCount: 0
                ),
            ]),
            'global' => new GlobalMetrics(
                totalEmails: $unreadCount,
                unreadCount: $unreadCount,
                savedCount: 0,
                forgottenSavedCount: 0,
                todayTotal: $unreadCount,
                activeRemindersCount: 0,
                engagedCount7d: 0,
                youtubePendingCount: 0,
                youtubeDiscoveredNames: [],
                youtubeRemainingCount: 0
            ),
        ]);

    app()->instance(EmailMetricsAggregator::class, $mock);
}

function seedSpotlightAndTodaySources(User $user, int $sourceCount = 4, int $emailsPerSource = 5): array
{
    $sources = [];

    for ($i = 0; $i < $sourceCount; $i++) {
        $source = Source::factory()->create([
            'source_name' => "Editorial Feed {$i}",
            'source_type' => SourceType::Email,
            'topic' => 'design',
            'status_tagging' => Source::STATUS_SUCCESS,
            'created_at' => now()->subDays(10),
        ]);

        UserSourceSetting::create([
            'user_id' => $user->id,
            'source_id' => $source->id,
            'status' => 'active',
            'is_favorite' => false,
            'watchlist_type' => null,
            'created_at' => now()->subDays(10),
        ]);

        for ($j = 0; $j < $emailsPerSource; $j++) {
            $sentAt = $j === 0
                ? now()->subMinutes(10 + $i)
                : now()->subHours(25 + ($i * $emailsPerSource) + $j);

            ExtractedEmail::factory()->create([
                'user_id' => $user->id,
                'source_id' => $source->id,
                'subject' => "Feed {$i} Edition {$j}",
                'sent_at' => $sentAt,
                'processed_at' => $sentAt,
                'read_at' => null,
                'saved_at' => null,
                'source_type' => 'email',
            ]);
        }

        $sources[] = $source;
    }

    $scorerMock = Mockery::mock(UpdateScorer::class);
    $scorerMock->shouldReceive('score')
        ->andReturn([
            'ranking' => 92,
            'label' => 92,
            'has_spike' => false,
            'source_age_hours' => 240,
        ]);
    app()->instance(UpdateScorer::class, $scorerMock);

    return $sources;
}

function assertUpdateRowActionsRendered(string $html): void
{
    expect($html)
        ->toContain('withRowActions(')
        ->toContain('data-row-actions')
        ->toContain('data-testid="update-row-actions-trigger')
        ->toContain('data-testid="save-toggle"')
        ->toContain('toggleWatchlist()')
        ->toContain('toggleFavorite()')
        ->toContain('toggleDisable()')
        ->toContain('Add to Watchlist')
        ->toContain('Remove from Watchlist')
        ->toContain('Add to Favorites')
        ->toContain('Remove from Favorites')
        ->toContain('Disable Source')
        ->toContain('Enable Source');
}

it('renders update row source actions across all update lists with initial source flags', function (): void {
    $user = User::factory()->create([
        'created_at' => now()->subDays(60),
        'preferences' => [
            'auto_tagging' => true,
            'home_feed' => ['pulse' => false, 'spotlight' => true],
        ],
    ]);
    $this->actingAs($user);

    // Seed Spotlight + Today candidates
    seedSpotlightAndTodaySources($user, sourceCount: 4, emailsPerSource: 5);

    // Seed a source that is favorited and on Watchlist, with saved + recently-read + today updates
    $flaggedSource = Source::factory()->create([
        'source_name' => 'Flagged Weekly',
        'source_type' => SourceType::Email,
        'topic' => 'design',
        'status_tagging' => Source::STATUS_SUCCESS,
    ]);
    UserSourceSetting::create([
        'user_id' => $user->id,
        'source_id' => $flaggedSource->id,
        'status' => 'active',
        'is_favorite' => true,
        'watchlist_type' => 'all',
    ]);

    ExtractedEmail::factory()->create([
        'user_id' => $user->id,
        'source_id' => $flaggedSource->id,
        'subject' => 'Flagged Unread Saved Item',
        'sent_at' => now()->subMinutes(5),
        'processed_at' => now()->subMinutes(5),
        'read_at' => null,
        'saved_at' => now()->subMinutes(4),
        'source_type' => 'email',
    ]);

    ExtractedEmail::factory()->create([
        'user_id' => $user->id,
        'source_id' => $flaggedSource->id,
        'subject' => 'Flagged Recently Read Item',
        'sent_at' => now()->subMinutes(30),
        'processed_at' => now()->subMinutes(30),
        'read_at' => now()->subMinutes(2),
        'engaged_at' => now()->subMinutes(2),
        'is_archived' => 1,
        'saved_at' => null,
        'source_type' => 'email',
    ]);

    // 1. UserUpdates: updates mode (Today + Spotlight + Watchlist)
    $home = Livewire::test(UserUpdates::class, ['mode' => 'updates'])
        ->call('loadFeeds');

    expect($home->get('updates'))->not->toBeEmpty()
        ->and($home->get('spotlight'))->not->toBeEmpty()
        ->and($home->get('watchlist'))->not->toBeEmpty();

    assertUpdateRowActionsRendered($home->html());

    // 2. UserUpdates: favorites, watchlist, saved, recently-read
    foreach (['favorites', 'watchlist', 'saved', 'recently-read'] as $mode) {
        $component = Livewire::test(UserUpdates::class, ['mode' => $mode])
            ->call('loadFeeds');

        expect($component->get('updates'))
            ->not->toBeEmpty("Expected updates to be populated in UserUpdates mode '{$mode}'");

        $html = $component->html();
        assertUpdateRowActionsRendered($html);
        expect($html)
            ->toContain('isSourceFavorited: true')
            ->toContain('isSourceWatched: true')
            ->toContain('isSourceDisabled: false');
    }

    // 3. Sources\ViewerList
    mockSourceRowMetricsAggregator($flaggedSource->id, 1);
    $sourceViewer = Livewire::test(ViewerList::class, ['sourceId' => $flaggedSource->id]);
    assertUpdateRowActionsRendered($sourceViewer->html());

    // 4. Topics\TopicList
    $topicList = Livewire::test(TopicList::class, ['topic' => 'design']);
    assertUpdateRowActionsRendered($topicList->html());
});

it('satisfies the binding DOM order, distinct trigger test ids, mobile flex-row, and init listener guard on an update row', function (): void {
    $user = User::factory()->create();
    $this->actingAs($user);

    $source = Source::factory()->create([
        'source_name' => 'Signal Notes',
        'source_type' => SourceType::Email,
    ]);
    UserSourceSetting::create([
        'user_id' => $user->id,
        'source_id' => $source->id,
        'status' => 'active',
        'is_favorite' => true,
        'watchlist_type' => 'all',
    ]);

    $email = ExtractedEmail::factory()->create([
        'user_id' => $user->id,
        'source_id' => $source->id,
        'subject' => 'Single Row Contract Check',
        'sent_at' => now()->subMinutes(5),
    ]);

    $dto = UpdateDTO::fromModel($email->load('source'), null, 'UTC', false)->toLeanArray();
    $dto['source']['is_favorite'] = true;
    $dto['source']['watchlist_type'] = 'all';
    $dto['source']['is_disabled'] = false;

    $html = view('livewire.updates.list.index', [
        'updates' => [$dto],
        'section' => 'recent',
        'timestampField' => 'sent_at',
    ])->render();

    assertUpdateRowActionsRendered($html);

    // One shared "..." trigger per row: it is always in the DOM and CSS shows it on hover (desktop) or always (mobile)
    preg_match_all('/data-testid="([^"]*update-row-actions-trigger[^"]*)"/', $html, $triggerMatches);
    expect($triggerMatches[1])->toBe(['update-row-actions-trigger-mobile']);

    // Trigger appears before the revealed cluster in the DOM for forward Tab navigation (Second plan round #2)
    $firstTriggerPos = strpos($html, 'data-testid="'.$triggerMatches[1][0].'"');
    $trayPos = strpos($html, 'data-testid="save-toggle"');
    expect($firstTriggerPos)->not->toBeFalse()
        ->and($trayPos)->not->toBeFalse()
        ->and($firstTriggerPos)->toBeLessThan($trayPos);

    // Mobile list card stays horizontal (!flex-row) (Second plan round #1)
    expect($html)->toContain('!flex-row');

    // Guard against duplicate disable-toggle-failed listener registration (Second plan round #3)
    expect($html)->toMatch('/if\s*\(\s*!\s*this\._disableFailedCleanup\s*\)/');

    // Escape guard attribute and non-colliding getters
    expect($html)
        ->toContain('data-row-actions-open')
        ->toContain('isSourceFavorite')
        ->toContain('isSourceWatched')
        ->toContain('isSourceDisabled')
        ->toContain('isSourceFavorited: true')
        ->toContain('isSourceWatched: true')
        ->toContain('isSourceDisabled: false');
});

it('omits the trigger and actions cluster when sourceId is null while keeping null-safe Alpine state', function (): void {
    $user = User::factory()->create();
    $this->actingAs($user);

    $email = ExtractedEmail::factory()->create([
        'user_id' => $user->id,
        'subject' => 'Orphan Update Without Source',
        'sent_at' => now()->subMinutes(5),
    ]);

    $dto = UpdateDTO::fromModel($email, null, 'UTC', false)->toLeanArray();
    $dto['source_id'] = null;
    $dto['source'] = [
        'id' => null,
        'name' => 'Unknown',
        'domain' => null,
        'is_favorite' => false,
        'watchlist_type' => null,
        'is_disabled' => false,
    ];

    $html = view('livewire.updates.list.index', [
        'updates' => [$dto],
        'section' => 'recent',
        'timestampField' => 'sent_at',
    ])->render();

    expect($html)
        ->toContain('sourceId: null')
        ->toContain('withRowActions(')
        ->not->toContain('update-row-actions-trigger')
        ->not->toContain('data-swipe=')
        ->not->toContain('data-testid="save-toggle"')
        ->not->toContain('aria-label="Source actions"')
        ->not->toContain('Add to Watchlist')
        ->not->toContain('Add to Favorites')
        ->not->toContain('Disable Source');
});

it('toggles favorite on, undoes it, and keeps the row on Favorites until the page reloads', function (): void {
    $user = User::factory()->create();
    $this->actingAs($user);

    $source = Source::factory()->create(['source_name' => 'Favorite Feed']);
    $setting = UserSourceSetting::create([
        'user_id' => $user->id,
        'source_id' => $source->id,
        'status' => 'active',
        'is_favorite' => false,
    ]);

    ExtractedEmail::factory()->create([
        'user_id' => $user->id,
        'source_id' => $source->id,
        'subject' => 'Favorite Journey Article',
        'sent_at' => now()->subMinutes(10),
    ]);

    // Off -> On
    Livewire::test(GlobalFavoriteHandler::class)
        ->dispatch('toggle-favorite', sourceId: $source->id)
        ->assertDispatched(
            'business.list.status.changed',
            action: 'items_favorite_toggled',
            ids: [$source->id],
            data: ['isFavorite' => true]
        );

    expect($setting->fresh()->is_favorite)->toBeTrue();

    $favorites = Livewire::test(UserUpdates::class, ['mode' => 'favorites'])
        ->call('loadFeeds')
        ->assertSee('Favorite Journey Article');

    // On -> Off (undo)
    Livewire::test(GlobalFavoriteHandler::class)
        ->dispatch('toggle-favorite', sourceId: $source->id)
        ->assertDispatched(
            'business.list.status.changed',
            action: 'items_favorite_toggled',
            ids: [$source->id],
            data: ['isFavorite' => false]
        );

    expect($setting->fresh()->is_favorite)->toBeFalse();

    $favorites
        ->dispatch(
            'business.list.status.changed',
            action: 'items_favorite_toggled',
            ids: [$source->id],
            data: ['isFavorite' => false]
        )
        ->assertSee('Favorite Journey Article');

    // A fresh visit no longer lists it.
    Livewire::test(UserUpdates::class, ['mode' => 'favorites'])
        ->call('loadFeeds')
        ->assertDontSee('Favorite Journey Article');

    // Off -> On again
    Livewire::test(GlobalFavoriteHandler::class)
        ->dispatch('toggle-favorite', sourceId: $source->id)
        ->assertDispatched(
            'business.list.status.changed',
            action: 'items_favorite_toggled',
            ids: [$source->id],
            data: ['isFavorite' => true]
        );

    expect($setting->fresh()->is_favorite)->toBeTrue();

    $favorites
        ->dispatch(
            'business.list.status.changed',
            action: 'items_favorite_toggled',
            ids: [$source->id],
            data: ['isFavorite' => true]
        )
        ->assertSee('Favorite Journey Article');
});

it('toggles watchlist on and off and reloads UserUpdates watchlist section', function (): void {
    $user = User::factory()->create([
        'preferences' => [
            'home_feed' => ['pulse' => false, 'spotlight' => false],
        ],
    ]);
    $this->actingAs($user);

    $source = Source::factory()->create(['source_name' => 'Watchlist Feed']);
    $setting = UserSourceSetting::create([
        'user_id' => $user->id,
        'source_id' => $source->id,
        'status' => 'active',
        'watchlist_type' => null,
    ]);

    ExtractedEmail::factory()->create([
        'user_id' => $user->id,
        'source_id' => $source->id,
        'subject' => 'Watched Breaking Update',
        'sent_at' => now()->subMinutes(10),
        'read_at' => null,
    ]);

    $home = Livewire::test(UserUpdates::class, ['mode' => 'updates'])
        ->call('loadFeeds');

    expect(collect($home->get('watchlist'))->pluck('subject')->all())
        ->not->toContain('Watched Breaking Update');

    // Off -> On
    Livewire::test(GlobalWatchlistHandler::class)
        ->dispatch('toggle-watchlist', sourceId: $source->id)
        ->assertDispatched(
            'business.list.status.changed',
            action: 'items_watchlist_toggled',
            ids: [$source->id],
            data: ['isWatchlistActive' => true]
        );

    expect($setting->fresh()->watchlist_type)->toBe('all');

    $home->dispatch(
        'business.list.status.changed',
        action: 'items_watchlist_toggled',
        ids: [$source->id],
        data: ['isWatchlistActive' => true]
    );

    expect(collect($home->get('watchlist'))->pluck('subject')->all())
        ->toContain('Watched Breaking Update');

    // On -> Off (undo)
    Livewire::test(GlobalWatchlistHandler::class)
        ->dispatch('toggle-watchlist', sourceId: $source->id)
        ->assertDispatched(
            'business.list.status.changed',
            action: 'items_watchlist_toggled',
            ids: [$source->id],
            data: ['isWatchlistActive' => false]
        );

    expect($setting->fresh()->watchlist_type)->toBeNull();

    $home->dispatch(
        'business.list.status.changed',
        action: 'items_watchlist_toggled',
        ids: [$source->id],
        data: ['isWatchlistActive' => false]
    );

    expect(collect($home->get('watchlist'))->pluck('subject')->all())
        ->not->toContain('Watched Breaking Update');
});

it('handles the first-time disable modal cancel, confirm, and re-enable undo flow', function (): void {
    $user = User::factory()->create([
        'preferences' => [],
    ]);
    $this->actingAs($user);

    $source = Source::factory()->create(['source_name' => 'Noisy Digest']);
    $setting = UserSourceSetting::create([
        'user_id' => $user->id,
        'source_id' => $source->id,
        'status' => 'active',
    ]);

    // First click opens modal without changing status
    $handler = Livewire::test(GlobalDisableHandler::class)
        ->dispatch('toggle-disable', sourceId: $source->id)
        ->assertSet('showFirstTimeModal', true);

    expect($setting->fresh()->status)->toBe('active');

    // Cancel reverts via disable-toggle-failed and keeps source active
    $handler
        ->call('cancelDisable')
        ->assertSet('showFirstTimeModal', false)
        ->assertDispatched('disable-toggle-failed', sourceId: $source->id);

    expect($setting->fresh()->status)->toBe('active')
        ->and($user->fresh()->preferences['has_seen_disable_modal'] ?? false)->toBeFalse();

    // Second click + Confirm disables source and persists has_seen_disable_modal
    $handler
        ->dispatch('toggle-disable', sourceId: $source->id)
        ->assertSet('showFirstTimeModal', true)
        ->call('confirmDisable')
        ->assertSet('showFirstTimeModal', false)
        ->assertDispatched(
            'business.list.status.changed',
            action: 'items_mute_toggled',
            ids: [$source->id],
            data: ['isSourceDisabled' => true]
        );

    expect($setting->fresh()->status)->toBe('disabled')
        ->and($user->fresh()->preferences['has_seen_disable_modal'] ?? false)->toBeTrue();

    // Undo (re-enable) toggles back to active without showing the first-time modal
    $handler
        ->dispatch('toggle-disable', sourceId: $source->id)
        ->assertSet('showFirstTimeModal', false)
        ->assertDispatched(
            'business.list.status.changed',
            action: 'items_mute_toggled',
            ids: [$source->id],
            data: ['isSourceDisabled' => false]
        );

    expect($setting->fresh()->status)->toBe('active');
});

it('keeps disabled source updates in Today updates for good but drops the source from Spotlight on reload in UserUpdates', function (): void {
    $user = User::factory()->create([
        'created_at' => now()->subDays(60),
        'preferences' => [
            'has_seen_disable_modal' => true,
            'home_feed' => ['pulse' => false, 'spotlight' => true],
        ],
    ]);
    $this->actingAs($user);

    seedSpotlightAndTodaySources($user, sourceCount: 4, emailsPerSource: 5);

    $home = Livewire::test(UserUpdates::class, ['mode' => 'updates'])
        ->call('loadFeeds');

    $spotlightItems = collect($home->get('spotlight'));
    $todayItems = collect($home->get('updates'));

    expect($spotlightItems)->not->toBeEmpty()
        ->and($todayItems)->not->toBeEmpty();

    $extractSourceId = static fn (array $item): int => (int) ($item['source']['id'] ?? $item['source_id'] ?? 0);

    $targetSourceId = $extractSourceId($spotlightItems->first());

    expect($targetSourceId)->toBeGreaterThan(0)
        ->and($todayItems->map($extractSourceId)->all())
        ->toContain($targetSourceId);

    Livewire::test(GlobalDisableHandler::class)
        ->dispatch('toggle-disable', sourceId: $targetSourceId)
        ->assertDispatched(
            'business.list.status.changed',
            action: 'items_mute_toggled',
            ids: [$targetSourceId],
            data: ['isSourceDisabled' => true]
        );

    $home->dispatch(
        'business.list.status.changed',
        action: 'items_mute_toggled',
        ids: [$targetSourceId],
        data: ['isSourceDisabled' => true]
    );

    $remainingTodaySourceIds = collect($home->get('updates'))
        ->map($extractSourceId)
        ->all();
    $remainingSpotlightSourceIds = collect($home->get('spotlight'))
        ->map($extractSourceId)
        ->all();

    expect($remainingTodaySourceIds)->toContain($targetSourceId)
        ->and($remainingSpotlightSourceIds)->toContain($targetSourceId);

    $reloaded = Livewire::test(UserUpdates::class, ['mode' => 'updates'])
        ->call('loadFeeds');

    // A disabled source only stops new content: its existing updates stay in the list, Spotlight leaves it out.
    expect(collect($reloaded->get('updates'))->map($extractSourceId)->all())->toContain($targetSourceId)
        ->and(collect($reloaded->get('spotlight'))->map($extractSourceId)->all())->not->toContain($targetSourceId);
});

it('keeps disabled source updates in Topics\\TopicList, also after reload', function (): void {
    $user = User::factory()->create([
        'preferences' => [
            'auto_tagging' => true,
            'has_seen_disable_modal' => true,
        ],
    ]);
    $this->actingAs($user);

    $keptSource = Source::factory()->create([
        'source_name' => 'Kept Design Feed',
        'topic' => 'design',
        'status_tagging' => Source::STATUS_SUCCESS,
    ]);
    $disabledSource = Source::factory()->create([
        'source_name' => 'Silenced Design Feed',
        'topic' => 'design',
        'status_tagging' => Source::STATUS_SUCCESS,
    ]);

    UserSourceSetting::create([
        'user_id' => $user->id,
        'source_id' => $keptSource->id,
        'status' => 'active',
    ]);
    UserSourceSetting::create([
        'user_id' => $user->id,
        'source_id' => $disabledSource->id,
        'status' => 'active',
    ]);

    ExtractedEmail::factory()->create([
        'user_id' => $user->id,
        'source_id' => $keptSource->id,
        'subject' => 'Still Wanted On Design',
        'sent_at' => now()->subMinutes(10),
    ]);
    ExtractedEmail::factory()->create([
        'user_id' => $user->id,
        'source_id' => $disabledSource->id,
        'subject' => 'Kept Until Reload On Disable',
        'sent_at' => now()->subMinutes(5),
    ]);

    $topicList = Livewire::test(TopicList::class, ['topic' => 'design'])
        ->assertSee('Still Wanted On Design')
        ->assertSee('Kept Until Reload On Disable');

    Livewire::test(GlobalDisableHandler::class)
        ->dispatch('toggle-disable', sourceId: $disabledSource->id);

    $topicList
        ->dispatch(
            'business.list.status.changed',
            action: 'items_mute_toggled',
            ids: [$disabledSource->id],
            data: ['isSourceDisabled' => true]
        )
        ->assertSee('Still Wanted On Design')
        ->assertSee('Kept Until Reload On Disable');

    Livewire::test(TopicList::class, ['topic' => 'design'])
        ->assertSee('Still Wanted On Design')
        ->assertSee('Kept Until Reload On Disable');
});

it('keeps saved items visible after disabling their source without reloading and reflects is_disabled on reload', function (): void {
    $user = User::factory()->create([
        'preferences' => [
            'has_seen_disable_modal' => true,
        ],
    ]);
    $this->actingAs($user);

    $source = Source::factory()->create(['source_name' => 'Saved Archive Source']);
    $setting = UserSourceSetting::create([
        'user_id' => $user->id,
        'source_id' => $source->id,
        'status' => 'active',
    ]);

    ExtractedEmail::factory()->create([
        'user_id' => $user->id,
        'source_id' => $source->id,
        'subject' => 'Saved Reference Post',
        'sent_at' => now()->subMinutes(20),
        'saved_at' => now()->subMinutes(5),
    ]);

    $saved = Livewire::test(UserUpdates::class, ['mode' => 'saved'])
        ->call('loadFeeds')
        ->assertSee('Saved Reference Post');

    expect($saved->get('updates')[0]['source']['is_disabled'] ?? null)->toBeFalse();

    Livewire::test(GlobalDisableHandler::class)
        ->dispatch('toggle-disable', sourceId: $source->id);

    $saved
        ->dispatch(
            'business.list.status.changed',
            action: 'items_mute_toggled',
            ids: [$source->id],
            data: ['isSourceDisabled' => true]
        )
        ->assertSee('Saved Reference Post');

    // Client SourceStateStore tracks isSourceDisabled in-session; server updates stay stale until reload.
    expect($setting->fresh()->status)->toBe('disabled')
        ->and($saved->get('updates')[0]['source']['is_disabled'] ?? null)->toBeFalse();

    $reloadedDisabled = Livewire::test(UserUpdates::class, ['mode' => 'saved'])
        ->call('loadFeeds');
    expect($reloadedDisabled->get('updates')[0]['source']['is_disabled'] ?? null)->toBeTrue();

    // Undo (re-enable)
    Livewire::test(GlobalDisableHandler::class)
        ->dispatch('toggle-disable', sourceId: $source->id);

    $saved
        ->dispatch(
            'business.list.status.changed',
            action: 'items_mute_toggled',
            ids: [$source->id],
            data: ['isSourceDisabled' => false]
        )
        ->assertSee('Saved Reference Post');

    expect($setting->fresh()->status)->toBe('active');

    $reloadedEnabled = Livewire::test(UserUpdates::class, ['mode' => 'saved'])
        ->call('loadFeeds');
    expect($reloadedEnabled->get('updates')[0]['source']['is_disabled'] ?? null)->toBeFalse();
});

it('prevents a non-owner from toggling favorite, watchlist, or disable on another user source', function (): void {
    $owner = User::factory()->create();
    $stranger = User::factory()->create([
        'preferences' => [
            'has_seen_disable_modal' => true,
        ],
    ]);

    $source = Source::factory()->create(['source_name' => 'Owner Only Source']);
    $ownerSetting = UserSourceSetting::create([
        'user_id' => $owner->id,
        'source_id' => $source->id,
        'status' => 'active',
        'is_favorite' => false,
        'watchlist_type' => null,
    ]);

    $this->actingAs($stranger);

    Livewire::test(GlobalFavoriteHandler::class)
        ->dispatch('toggle-favorite', sourceId: $source->id)
        ->assertDispatched('favorite-toggle-failed', sourceId: $source->id);

    Livewire::test(GlobalWatchlistHandler::class)
        ->dispatch('toggle-watchlist', sourceId: $source->id)
        ->assertDispatched('watchlist-toggle-failed', sourceId: $source->id);

    Livewire::test(GlobalDisableHandler::class)
        ->dispatch('toggle-disable', sourceId: $source->id)
        ->assertDispatched('disable-toggle-failed', sourceId: $source->id);

    $ownerSetting->refresh();
    expect($ownerSetting->is_favorite)->toBeFalse()
        ->and($ownerSetting->watchlist_type)->toBeNull()
        ->and($ownerSetting->status)->toBe('active')
        ->and(UserSourceSetting::where('user_id', $stranger->id)->where('source_id', $source->id)->exists())->toBeFalse();
});

it('prevents a non-owner from marking another user source as less', function (): void {
    $owner = User::factory()->create();
    $stranger = User::factory()->create();

    $source = Source::factory()->create(['source_name' => 'Owner Only Less Source']);
    UserSourceSetting::create([
        'user_id' => $owner->id,
        'source_id' => $source->id,
        'status' => 'active',
    ]);

    $this->actingAs($stranger);

    Livewire::test(UserUpdates::class)
        ->call('lessFromSource', $source->id)
        ->assertDispatched('less-toggle-failed', sourceId: $source->id);

    expect(UserSourceSetting::where('user_id', $stranger->id)->where('source_id', $source->id)->exists())->toBeFalse()
        ->and($stranger->can('view', $source))->toBeFalse();
});

it('renders the Save toggle inside the actions cluster as first or last button and keeps Play in the hover bar', function (): void {
    $user = User::factory()->create();
    $this->actingAs($user);

    // Create an extra source so the update ID and source ID differ.
    Source::factory()->create(['source_name' => 'Offset Source']);

    $videoSource = Source::factory()->create([
        'source_name' => 'Video Channel Feed',
        'source_type' => SourceType::Rss,
    ]);
    UserSourceSetting::create([
        'user_id' => $user->id,
        'source_id' => $videoSource->id,
        'status' => 'active',
        'is_favorite' => false,
        'watchlist_type' => null,
    ]);

    $email = ExtractedEmail::factory()->create([
        'user_id' => $user->id,
        'source_id' => $videoSource->id,
        'subject' => 'Saved YouTube Episode',
        'source_type' => SourceType::Rss,
        'sent_at' => now()->subMinutes(10),
        'saved_at' => now()->subMinutes(3),
    ]);

    expect($email->id)->not->toBe($videoSource->id);

    $dto = UpdateDTO::fromModel($email->load('source'), null, 'UTC', false)->toLeanArray();
    $dto['youtube_video_id'] = 'dQw4w9WgXcQ';
    $dto['source']['is_favorite'] = false;
    $dto['source']['watchlist_type'] = null;
    $dto['source']['is_disabled'] = false;

    $html = view('livewire.updates.list.index', [
        'updates' => [$dto],
        'section' => 'today',
        'collectionItemType' => 'updates',
        'timestampField' => 'sent_at',
    ])->render();

    $normalized = preg_replace('/(?<=[\s])@([a-zA-Z0-9_.:-]+)=/', 'x-on:$1=', $html) ?? $html;
    $normalized = preg_replace('/(?<=[\s]):([a-zA-Z0-9_.-]+)=/', 'x-bind:$1=', $normalized) ?? $normalized;

    $dom = new DOMDocument('1.0', 'UTF-8');
    $previous = libxml_use_internal_errors(true);
    $dom->loadHTML('<?xml encoding="UTF-8">'.$normalized, LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD);
    libxml_clear_errors();
    libxml_use_internal_errors($previous);

    $xpath = new DOMXPath($dom);

    // 1. Save toggle renders inside the revealed actions cluster as first or last button, targeting the update ID.
    $trayNodes = $xpath->query('//*[contains(@class, "absolute") and contains(@class, "inset-y-0")][.//button[@data-testid="save-toggle"]]');
    expect($trayNodes)->not->toBeFalse()
        ->and($trayNodes->length)->toBeGreaterThanOrEqual(1);

    /** @var DOMElement $tray */
    $tray = $trayNodes->item(0);
    $trayButtons = [];
    foreach ($xpath->query('.//button', $tray) ?: [] as $btn) {
        if ($btn instanceof DOMElement) {
            $trayButtons[] = $btn;
        }
    }

    expect(count($trayButtons))->toBeGreaterThanOrEqual(4);

    $saveIndexes = [];
    $saveButton = null;
    foreach ($trayButtons as $index => $btn) {
        $testId = $btn->getAttribute('data-testid');
        $xData = $btn->getAttribute('x-data');
        if ($testId === 'save-toggle' || str_contains($xData, 'saveToggle')) {
            $saveIndexes[] = $index;
            $saveButton = $btn;
        }
    }

    expect($saveIndexes)->toHaveCount(1, 'Expected Save toggle to render inside the actions cluster')
        ->and(in_array($saveIndexes[0], [0, count($trayButtons) - 1], true))
        ->toBeTrue('Expected Save toggle to be the first or last button in the actions tray');

    expect($saveButton)->toBeInstanceOf(DOMElement::class);
    $saveClick = $saveButton->getAttribute('x-on:click.stop').' '.$saveButton->getAttribute('x-on:click');
    $trayHtml = $tray->ownerDocument->saveHTML($tray) ?: '';
    expect(
        str_contains($saveClick, 'toggleSave')
        || str_contains($saveClick, 'toggle-save')
        || str_contains($trayHtml, 'saveToggle(')
    )->toBeTrue('Expected Save toggle inside tray to trigger save/unsave');

    expect($html)->toContain('isSaved: true');

    // 2. Play stays in the hover bar (outside the tray) and isSaved no longer forces the hover bar open at rest.
    $playNodes = $xpath->query('.//button[@aria-label="Watch"]');
    expect($playNodes)->not->toBeFalse()
        ->and($playNodes->length)->toBe(1);

    /** @var DOMElement $playButton */
    $playButton = $playNodes->item(0);

    $insideTray = false;
    $hasHoverRevealAncestor = false;
    $node = $playButton->parentNode;
    while ($node instanceof DOMElement) {
        if ($node->isSameNode($tray)) {
            $insideTray = true;
        }

        $classes = $node->getAttribute('class').' '.$node->getAttribute('x-bind:class');
        if (str_contains($classes, 'group-hover')) {
            $hasHoverRevealAncestor = true;
        }

        if (str_starts_with($node->getAttribute('wire:key'), 'list-item-')) {
            break;
        }

        expect($node->getAttribute('x-bind:class'))
            ->not->toContain('isSaved', 'isSaved must no longer keep the Play hover bar open at rest');

        $node = $node->parentNode;
    }

    expect($insideTray)->toBeFalse('Expected Play button to remain outside the actions tray')
        ->and($hasHoverRevealAncestor)->toBeFalse('Expected Play button to be visible at rest, after the date in the subject line');
});

it('keeps an unwatched row on the Watchlist page until the page reloads, so the click can be undone', function (): void {
    $user = User::factory()->create();
    $this->actingAs($user);

    $source = Source::factory()->create(['source_name' => 'Watch Undo Feed']);
    UserSourceSetting::create([
        'user_id' => $user->id,
        'source_id' => $source->id,
        'status' => 'active',
        'watchlist_type' => null,
    ]);
    ExtractedEmail::factory()->create([
        'user_id' => $user->id,
        'source_id' => $source->id,
        'subject' => 'Watch Undo Article',
        'sent_at' => now()->subMinutes(10),
        'read_at' => null,
    ]);

    $toggle = fn (bool $active) => Livewire::test(GlobalWatchlistHandler::class)
        ->dispatch('toggle-watchlist', sourceId: $source->id)
        ->assertDispatched('business.list.status.changed', action: 'items_watchlist_toggled', ids: [$source->id], data: ['isWatchlistActive' => $active]);
    $subjects = fn ($component) => collect($component->get('watchlist'))->pluck('subject')->all();

    $toggle(true);
    $page = Livewire::test(UserUpdates::class, ['mode' => 'watchlist'])->call('loadFeeds');
    expect($subjects($page))->toContain('Watch Undo Article');

    // Unwatch from the page: the row stays.
    $toggle(false);
    $page->dispatch('business.list.status.changed', action: 'items_watchlist_toggled', ids: [$source->id], data: ['isWatchlistActive' => false]);
    expect($subjects($page))->toContain('Watch Undo Article');

    // Undo: still there.
    $toggle(true);
    $page->dispatch('business.list.status.changed', action: 'items_watchlist_toggled', ids: [$source->id], data: ['isWatchlistActive' => true]);
    expect($subjects($page))->toContain('Watch Undo Article');

    // Unwatch again, then a fresh visit no longer lists it.
    $toggle(false);
    $page->dispatch('business.list.status.changed', action: 'items_watchlist_toggled', ids: [$source->id], data: ['isWatchlistActive' => false]);
    expect($subjects($page))->toContain('Watch Undo Article');
    expect($subjects(Livewire::test(UserUpdates::class, ['mode' => 'watchlist'])->call('loadFeeds')))->not->toContain('Watch Undo Article');
});
