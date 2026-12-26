<?php

declare(strict_types=1);

use App\Enums\SourceType;
use App\Livewire\GlobalFavoriteHandler;
use App\Livewire\GlobalWatchlistHandler;
use App\Models\Source;
use App\Models\User;
use App\Models\UserSourceSetting;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Once;
use Livewire\Livewire;
use Tests\TestCase;

beforeEach(function (): void {
    Cache::flush();
    Once::flush();
});

/**
 * @return array{0: User, 1: Source, 2: UserSourceSetting}
 */
function rowActionsJourneySetup(TestCase $case): array
{
    $user = User::factory()->create();
    $case->actingAs($user);

    $source = Source::factory()->create([
        'source_name' => 'Row Actions Source',
        'source_type' => SourceType::Email,
        'created_at' => now()->subDays(10),
    ]);
    $setting = UserSourceSetting::factory()->create([
        'user_id' => $user->id,
        'source_id' => $source->id,
        'status' => 'active',
        'is_favorite' => false,
        'watchlist_type' => null,
    ]);

    return [$user, $source, $setting];
}

/**
 * Source payload as the lists build it, from the current database state.
 *
 * @return array<string, mixed>
 */
function rowActionsJourneySourceData(Source $source, UserSourceSetting $setting): array
{
    $setting->refresh();

    return [
        'id' => $source->id,
        'name' => 'Row Actions Source',
        'source_name' => 'Row Actions Source',
        'slug' => 'row-actions-source',
        'domain' => 'row-actions.example.com',
        'is_favorite' => (bool) $setting->is_favorite,
        'is_disabled' => false,
        'watchlist_type' => $setting->watchlist_type,
        'unread_count' => 0,
    ];
}

function rowActionsJourneyUpdateRow(Source $source, UserSourceSetting $setting, bool $withSource = true, bool $swipe = true): string
{
    $sourceData = rowActionsJourneySourceData($source, $setting);

    return view('livewire.updates.list.item', [
        'update' => [
            'id' => 4242,
            'subject' => 'Row actions update',
            'sent_at' => now()->subHours(2)->toIso8601String(),
            'read_at' => null,
            'source_id' => $withSource ? $source->id : null,
            'source' => $withSource ? $sourceData : [],
        ],
        'rowSwipe' => $swipe,
        'timestampField' => 'sent_at',
        'section' => 'all',
        'collectionItemType' => 'updates',
    ])->render();
}

function rowActionsJourneySourceRow(Source $source, UserSourceSetting $setting): string
{
    return view('livewire.sources.list.item', [
        'source' => rowActionsJourneySourceData($source, $setting) + ['source_type' => 'email'],
    ])->render();
}

it('follows watchlist on, off, on again in the update row', function (): void {
    [, $source, $setting] = rowActionsJourneySetup($this);

    // Step 0: nothing watched.
    $html = rowActionsJourneyUpdateRow($source, $setting);
    expect($html)
        ->toContain('data-testid="update-row-indicator-watchlist"')
        ->toContain('isSourceWatched: false')
        ->not->toContain('isSourceWatched: true');

    // Step 1: watch on -> server state flips, the row carries it into the indicator state.
    Livewire::test(GlobalWatchlistHandler::class)
        ->dispatch('toggle-watchlist', sourceId: $source->id)
        ->assertDispatched('watchlist-toggled', sourceId: $source->id, isWatchlistActive: true);

    expect($setting->fresh()->watchlist_type)->not->toBeNull();
    $html = rowActionsJourneyUpdateRow($source, $setting);
    expect($html)->toContain('isSourceWatched: true')->not->toContain('isSourceWatched: false');

    // Step 2: watch off -> indicator state gone.
    Livewire::test(GlobalWatchlistHandler::class)
        ->dispatch('toggle-watchlist', sourceId: $source->id)
        ->assertDispatched('watchlist-toggled', sourceId: $source->id, isWatchlistActive: false);

    expect($setting->fresh()->watchlist_type)->toBeNull();
    $html = rowActionsJourneyUpdateRow($source, $setting);
    expect($html)->toContain('isSourceWatched: false')->not->toContain('isSourceWatched: true');

    // Step 3: on again.
    Livewire::test(GlobalWatchlistHandler::class)
        ->dispatch('toggle-watchlist', sourceId: $source->id)
        ->assertDispatched('watchlist-toggled', sourceId: $source->id, isWatchlistActive: true);

    $html = rowActionsJourneyUpdateRow($source, $setting);
    expect($setting->fresh()->watchlist_type)->not->toBeNull()
        ->and($html)->toContain('isSourceWatched: true');
});

it('follows favorite on, off, on again in the update row and does not touch the watch state', function (): void {
    [, $source, $setting] = rowActionsJourneySetup($this);

    $html = rowActionsJourneyUpdateRow($source, $setting);
    expect($html)
        ->toContain('data-testid="update-row-indicator-favorite"')
        ->toContain('isSourceFavorited: false');

    foreach ([true, false, true] as $step => $expected) {
        Livewire::test(GlobalFavoriteHandler::class)
            ->dispatch('toggle-favorite', sourceId: $source->id)
            ->assertDispatched('favorite-toggled', sourceId: $source->id, isFavorite: $expected);

        $html = rowActionsJourneyUpdateRow($source, $setting);

        expect((bool) $setting->fresh()->is_favorite)->toBe($expected, "favorite state after step {$step}")
            ->and($html)->toContain('isSourceFavorited: '.($expected ? 'true' : 'false'))
            ->and($html)->toContain('isSourceWatched: false');
    }
});

it('renders the same row-actions component in source rows and update rows', function (): void {
    [, $source, $setting] = rowActionsJourneySetup($this);

    $updateRow = rowActionsJourneyUpdateRow($source, $setting);
    $sourceRow = rowActionsJourneySourceRow($source, $setting);

    foreach ([$updateRow, $sourceRow] as $html) {
        expect($html)
            ->toContain('data-row-actions data-swipe=')
            ->toContain('data-testid="update-row-indicator-watchlist"')
            ->toContain('data-testid="update-row-indicator-favorite"')
            ->toContain('data-testid="update-row-indicator-disable"')
            ->toContain('toggleWatchlist()')
            ->toContain('toggleFavorite()')
            ->toContain('toggleDisable()');
    }

    // The update row alone also offers Save; the source row never does.
    expect($updateRow)->toContain('data-testid="save-toggle"')
        ->and($sourceRow)->not->toContain('data-testid="save-toggle"');

    // Both state the same watch/favorite flags after the same toggles.
    Livewire::test(GlobalWatchlistHandler::class)->dispatch('toggle-watchlist', sourceId: $source->id);
    Livewire::test(GlobalFavoriteHandler::class)->dispatch('toggle-favorite', sourceId: $source->id);

    $updateRow = rowActionsJourneyUpdateRow($source, $setting);
    $sourceRow = rowActionsJourneySourceRow($source, $setting);

    expect($updateRow)->toContain('isSourceWatched: true')->toContain('isSourceFavorited: true');
    // The source row seeds sourceListItem(id, muted, favorite, watched, ...).
    expect($sourceRow)->toMatch('/sourceListItem\(\d+, false, true, true,/');

    // Undo both: both rows return to the resting state.
    Livewire::test(GlobalWatchlistHandler::class)->dispatch('toggle-watchlist', sourceId: $source->id);
    Livewire::test(GlobalFavoriteHandler::class)->dispatch('toggle-favorite', sourceId: $source->id);

    $updateRow = rowActionsJourneyUpdateRow($source, $setting);
    $sourceRow = rowActionsJourneySourceRow($source, $setting);

    expect($updateRow)->toContain('isSourceWatched: false')->toContain('isSourceFavorited: false');
    expect($sourceRow)->toMatch('/sourceListItem\(\d+, false, false, false,/');
});

it('gives rows that swipe touch handlers and rows without a source none', function (): void {
    [, $source, $setting] = rowActionsJourneySetup($this);

    // Update row with a source: touch handlers and the actions cluster.
    $withSource = rowActionsJourneyUpdateRow($source, $setting);
    expect($withSource)
        ->toContain('x-on:touchstart.passive="handleTouchStart"')
        ->toContain('x-on:touchend.passive="handleTouchEnd"')
        ->toContain('data-row-actions data-swipe="true"');

    // Same row where swiping is off (reader layer): no handlers, cluster marked as non-swiping.
    $noSwipe = rowActionsJourneyUpdateRow($source, $setting, swipe: false);
    expect($noSwipe)
        ->not->toContain('handleTouchStart')
        ->toContain('data-swipe="false"');

    // Row without a source: no handlers and no actions cluster, even though swipe was requested.
    $noSource = rowActionsJourneyUpdateRow($source, $setting, withSource: false);
    expect($noSource)
        ->toContain('Row actions update')
        ->not->toContain('handleTouchStart')
        ->not->toContain('handleTouchMove')
        ->not->toContain('data-row-actions data-swipe=')
        ->not->toContain('update-row-indicator-watchlist');

    // And back: the sourced row has everything again.
    expect(rowActionsJourneyUpdateRow($source, $setting))->toContain('handleTouchStart')->toContain('data-row-actions data-swipe=');
});
