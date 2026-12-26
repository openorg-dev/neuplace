<?php

declare(strict_types=1);

use App\Cache\FavoritesCache;
use App\Domain\Sources\DTO\SourceDTO;
use App\Livewire\Sources\Favorites;
use App\Livewire\Sources\Recent;
use App\Livewire\Sources\ViewerList;
use App\Models\ExtractedEmail;
use App\Models\Source;
use App\Models\User;
use App\Models\UserSourceSetting;
use App\Services\SourceService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function () {
    // Allow 'disabled' status on SQLite where the MySQL-only enum extension is not applied.
    DB::statement('PRAGMA ignore_check_constraints = 1;');

    $this->user = User::factory()->create();
    $this->actingAs($this->user);
});

function sidebarSource(User $user, string $name, array $settings = []): Source
{
    $source = Source::factory()->create(['source_name' => $name]);

    UserSourceSetting::create(['user_id' => $user->id, 'source_id' => $source->id, 'status' => 'active', ...$settings]);

    return $source;
}

function readFrom(User $user, Source $source, ?string $engagedAt): void
{
    ExtractedEmail::factory()->create([
        'user_id' => $user->id,
        'source_id' => $source->id,
        'engaged_at' => $engagedAt,
    ]);
}

function recentlyReadNames(User $user, int $limit = 5): array
{
    return app(SourceService::class)->getUserRecentlyReadSources($user->id, $limit)->pluck('source_name')->all();
}

it('lists the sources the user read from, most recent first and each once', function () {
    $older = sidebarSource($this->user, 'Older');
    $newer = sidebarSource($this->user, 'Newer');

    readFrom($this->user, $older, now()->subDays(2)->toDateTimeString());
    readFrom($this->user, $newer, now()->subDay()->toDateTimeString());
    readFrom($this->user, $older, now()->subDays(3)->toDateTimeString());

    expect(recentlyReadNames($this->user))->toBe(['Newer', 'Older']);
});

it('leaves out unread sources, disabled sources and other users\' reading', function () {
    readFrom($this->user, sidebarSource($this->user, 'Never read'), null);
    readFrom($this->user, sidebarSource($this->user, 'Disabled', ['status' => 'disabled']), now()->toDateTimeString());

    $shared = sidebarSource($this->user, 'Read by someone else');
    readFrom(User::factory()->create(), $shared, now()->toDateTimeString());

    expect(recentlyReadNames($this->user))->toBe([]);
});

it('keeps to the limit', function () {
    foreach (range(1, 7) as $i) {
        readFrom($this->user, sidebarSource($this->user, "Source {$i}"), now()->subMinutes($i)->toDateTimeString());
    }

    expect(recentlyReadNames($this->user))->toHaveCount(5);
});

/*
 * Empty sidebar sections render nothing at all (including their heading);
 * non-empty sections show non-favorite sources too.
 */
it('shows recently read sources, and nothing at all when there are none', function () {
    Livewire::test(Recent::class)
        ->assertDontSee('Stratechery')
        ->assertDontSee('Recent');

    readFrom($this->user, sidebarSource($this->user, 'Stratechery'), now()->toDateTimeString());

    Livewire::test(Recent::class)
        ->assertSee('Stratechery')
        ->assertDontSee('Recent')
        ->assertDontSee('x-show="isFavorite"', escape: false);
});

it('shows favorite sources only when there are favorites', function () {
    Livewire::test(Favorites::class)
        ->assertDontSee('Starred')
        ->assertDontSee('Favorites');

    sidebarSource($this->user, 'Starred', ['is_favorite' => true]);
    // Toggling a favorite invalidates FavoritesCache in UserSourceSettingService.
    FavoritesCache::invalidate($this->user->id);

    Livewire::test(Favorites::class)
        ->assertSee('Starred')
        ->assertDontSee('Favorites');
});

it('refreshes the favorites list when a source is favorited or unfavorited', function () {
    $component = Livewire::test(Favorites::class)
        ->assertDontSee('Newly Starred');

    sidebarSource($this->user, 'Newly Starred', ['is_favorite' => true]);
    FavoritesCache::invalidate($this->user->id);

    $component->dispatch('favorite-toggled')
        ->assertSee('Newly Starred');
});

it('leaves favorites out of recently read, since they sit just below it', function () {
    readFrom($this->user, sidebarSource($this->user, 'Starred', ['is_favorite' => true]), now()->toDateTimeString());
    readFrom($this->user, sidebarSource($this->user, 'Plain'), now()->toDateTimeString());

    expect(recentlyReadNames($this->user))->toBe(['Plain']);
});

/*
 * The blue dot tracks items arriving after last_viewed_at, not accumulated unread items.
 */
it('lights the dot only for mail that arrived after the last visit', function () {
    $source = sidebarSource($this->user, 'Visited', ['last_viewed_at' => now()->subHour()]);
    $hasNew = fn () => SourceDTO::fromModel(
        app(SourceService::class)->getUserRecentlyReadSources($this->user->id)->first()
    )->has_new_since_visit;

    ExtractedEmail::factory()->create([
        'user_id' => $this->user->id, 'source_id' => $source->id,
        'sent_at' => now()->subHours(2), 'read_at' => null, 'engaged_at' => now()->subHours(3),
    ]);
    expect($hasNew())->toBeFalse();

    ExtractedEmail::factory()->create([
        'user_id' => $this->user->id, 'source_id' => $source->id,
        'sent_at' => now()->subMinutes(5), 'read_at' => null,
    ]);
    expect($hasNew())->toBeTrue();
});

it('records the visit when a source is opened', function () {
    $source = sidebarSource($this->user, 'Opened', ['last_viewed_at' => now()->subDay()]);

    Livewire::test(ViewerList::class, ['sourceId' => $source->id]);

    $viewedAt = UserSourceSetting::where('user_id', $this->user->id)->where('source_id', $source->id)->value('last_viewed_at');
    expect(Carbon::parse($viewedAt)->greaterThan(now()->subMinute()))->toBeTrue();
});

/*
 * Placeholder renders only when both Recent and Favorites are empty.
 */
it('shows a placeholder only while the whole sidebar is empty', function () {
    $placeholder = 'Sources you read and favorite will gather here.';

    Livewire::test(Favorites::class)
        ->assertSee($placeholder);

    readFrom($this->user, sidebarSource($this->user, 'Read once'), now()->toDateTimeString());

    Livewire::test(Favorites::class)
        ->assertDontSee($placeholder);
});

/*
 * Placeholder must clear when an update is read in an open session, matching Recent's refresh.
 */
it('drops the placeholder when an update is read in an open session', function () {
    $placeholder = 'Sources you read and favorite will gather here.';

    $sidebar = Livewire::test(Favorites::class)
        ->assertSee($placeholder);

    readFrom($this->user, sidebarSource($this->user, 'Read once'), now()->toDateTimeString());

    $sidebar->dispatch('business.update.status.changed')
        ->assertDontSee($placeholder);
});

it('seeds the global unread count in the sidebar layout', function () {
    $activeSource = sidebarSource($this->user, 'Active Feed');
    $disabledSource = sidebarSource($this->user, 'Muted Feed', ['status' => 'disabled']);

    ExtractedEmail::factory()->count(3)->create([
        'user_id' => $this->user->id,
        'source_id' => $activeSource->id,
        'read_at' => null,
        'saved_at' => null,
    ]);

    // A read update is not counted; a muted source's existing updates stay in the lists, so they are counted
    ExtractedEmail::factory()->create([
        'user_id' => $this->user->id,
        'source_id' => $activeSource->id,
        'read_at' => now(),
        'saved_at' => null,
    ]);
    ExtractedEmail::factory()->create([
        'user_id' => $this->user->id,
        'source_id' => $disabledSource->id,
        'read_at' => null,
        'saved_at' => null,
    ]);

    $this->blade('<x-layouts.app.shell>body</x-layouts.app.shell>')
        ->assertSee('setTotalUnread(4)', escape: false);
});
