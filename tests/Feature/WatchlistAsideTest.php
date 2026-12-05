<?php

declare(strict_types=1);

use App\Constants\ListAction;
use App\Livewire\Sources\Favorites;
use App\Models\ExtractedEmail;
use App\Models\Source;
use App\Models\User;
use App\Models\UserSourceSetting;
use App\Services\SourceService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function () {
    DB::statement('PRAGMA ignore_check_constraints = 1;');

    $this->user = User::factory()->create();
    $this->actingAs($this->user);
});

function createAsideSource(User $user, string $name, array $settings = [], ?string $sentAt = null): Source
{
    $source = Source::factory()->create(['source_name' => $name]);

    UserSourceSetting::create([
        'user_id' => $user->id,
        'source_id' => $source->id,
        'status' => 'active',
        ...$settings,
    ]);

    if ($sentAt !== null) {
        ExtractedEmail::factory()->create([
            'user_id' => $user->id,
            'source_id' => $source->id,
            'sent_at' => $sentAt,
            'read_at' => null,
            'saved_at' => null,
        ]);
    }

    return $source;
}

it('returns only watched sources ordered by last email sent', function () {
    createAsideSource($this->user, 'Favorite Only', ['is_favorite' => true], now()->toDateTimeString());
    createAsideSource($this->user, 'Older Watched', ['watchlist_type' => 'all'], now()->subHours(5)->toDateTimeString());
    createAsideSource($this->user, 'Newer Watched', ['watchlist_type' => 'all'], now()->subHour()->toDateTimeString());

    $names = app(SourceService::class)
        ->getUserWatchedWithCounts($this->user->id, false)
        ->pluck('source_name')
        ->all();

    expect($names)->toBe(['Newer Watched', 'Older Watched']);
});

it('renders watched sources in watchlist mode without pinned grouping or skeleton', function () {
    createAsideSource($this->user, 'Watched Alpha', ['watchlist_type' => 'all', 'is_pinned' => true], now()->subHour()->toDateTimeString());
    createAsideSource($this->user, 'Favorite Only', ['is_favorite' => true], now()->toDateTimeString());

    Livewire::test(Favorites::class, ['sourceType' => 'watchlist'])
        ->assertSee('Watched Alpha')
        ->assertDontSee('Favorite Only')
        ->assertDontSee('Pinned')
        ->assertSee('Remove from Watchlist')
        ->assertDontSee('Sources you read and favorite will gather here.')
        ->assertSee("key: 'watchlist', hasItems: true", escape: false);
});

it('hides watchlist aside state and skips empty skeleton when no sources are watched', function () {
    createAsideSource($this->user, 'Favorite Only', ['is_favorite' => true], now()->toDateTimeString());

    Livewire::test(Favorites::class, ['sourceType' => 'watchlist'])
        ->assertDontSee('Favorite Only')
        ->assertDontSee('Sources you read and favorite will gather here.')
        ->assertSee("key: 'watchlist', hasItems: false", escape: false);
});

it('updates watchlist on watchlist events and ignores favorite-only events', function () {
    $source = createAsideSource($this->user, 'Watched Feed', ['watchlist_type' => 'all'], now()->toDateTimeString());

    $watchlistComponent = Livewire::test(Favorites::class, ['sourceType' => 'watchlist'])
        ->assertSee('Watched Feed');

    UserSourceSetting::where('user_id', $this->user->id)
        ->where('source_id', $source->id)
        ->update(['watchlist_type' => null]);

    // Favorite events must not trigger a watchlist reload
    $watchlistComponent
        ->dispatch('favorite-toggled')
        ->dispatch('business.list.status.changed', action: ListAction::ITEMS_FAVORITE_TOGGLED)
        ->assertSee('Watched Feed');

    // Watchlist toggle refreshes and flips state to empty
    $watchlistComponent
        ->dispatch('watchlist-toggled')
        ->assertDontSee('Watched Feed')
        ->assertSee("key: 'watchlist', hasItems: false", escape: false);
});

it('keeps favorites unaffected by watchlist toggle events', function () {
    $source = createAsideSource($this->user, 'Fav Feed', ['is_favorite' => true], now()->toDateTimeString());

    $favoritesComponent = Livewire::test(Favorites::class)
        ->assertSee('Fav Feed');

    UserSourceSetting::where('user_id', $this->user->id)
        ->where('source_id', $source->id)
        ->update(['is_favorite' => false]);

    $favoritesComponent
        ->dispatch('watchlist-toggled')
        ->dispatch('business.list.status.changed', action: ListAction::ITEMS_WATCHLIST_TOGGLED)
        ->assertSee('Fav Feed');

    $favoritesComponent
        ->dispatch('favorite-toggled')
        ->assertDontSee('Fav Feed');
});
