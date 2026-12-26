<?php

declare(strict_types=1);

use App\Cache\WatchlistCache;
use App\Domain\Updates\SpotlightEngine;
use App\Domain\Updates\WatchlistService;
use App\Livewire\GlobalMarkReadHandler;
use App\Livewire\Settings\AsideSettings;
use App\Livewire\UserUpdates;
use App\Models\ExtractedEmail;
use App\Models\Integration;
use App\Models\Source;
use App\Models\User;
use App\Models\UserSourceSetting;
use App\Recon\ReconEngine;
use App\Services\NotificationService;
use App\Services\UserSourceSettingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function () {
    DB::statement('PRAGMA ignore_check_constraints = 1;');

    $this->user = User::factory()->create([
        'preferences' => [
            'appearance' => ['show_background' => false],
            'aside' => [
                'widgets' => [
                    ['type' => 'recent', 'enabled' => true],
                ],
            ],
        ],
    ]);
    $this->actingAs($this->user);
});

it('defaults showsPulse and showsSpotlight to true when home_feed preference is missing', function () {
    expect($this->user->showsPulse())->toBeTrue()
        ->and($this->user->showsSpotlight())->toBeTrue();
});

it('saves home_feed via setPreference without touching sibling preference keys', function () {
    $this->user->setPreference('home_feed', ['pulse' => false, 'spotlight' => true]);

    $fresh = $this->user->fresh();

    expect($fresh->showsPulse())->toBeFalse()
        ->and($fresh->showsSpotlight())->toBeTrue()
        ->and($fresh->preferences['appearance'])->toBe(['show_background' => false])
        ->and($fresh->preferences['aside']['widgets'])->toBe([
            ['type' => 'recent', 'enabled' => true],
        ]);
});

it('renders pulse-feed when pulse is on and skips NotificationService when pulse is off', function () {
    Livewire::test(UserUpdates::class)
        ->call('loadFeeds')
        ->assertSeeLivewire('pulse.pulse-feed');

    $this->user->setPreference('home_feed', ['pulse' => false, 'spotlight' => true]);

    $this->mock(NotificationService::class, function ($mock) {
        $mock->shouldNotReceive('getPulseCandidates');
    });

    $component = Livewire::test(UserUpdates::class)
        ->call('loadFeeds')
        ->assertDontSeeLivewire('pulse.pulse-feed');

});

it('skips Spotlight module and poll when spotlight is off while keeping Watchlist populated', function () {
    $this->user->setPreference('home_feed', ['pulse' => true, 'spotlight' => false]);

    $source = Source::factory()->create(['source_name' => 'Watchlist Source']);
    UserSourceSetting::create([
        'user_id' => $this->user->id,
        'source_id' => $source->id,
        'status' => 'active',
        'watchlist_type' => 'high',
    ]);

    $email = ExtractedEmail::factory()->create([
        'user_id' => $this->user->id,
        'source_id' => $source->id,
        'subject' => 'Fresh Watchlist Update',
        'sent_at' => now()->subMinutes(10),
        'read_at' => null,
    ]);

    $this->mock(ReconEngine::class, function ($mock) {
        $mock->shouldNotReceive('runModule')->with('spotlight', Mockery::any(), Mockery::any());
        $mock->shouldReceive('runModule')->with('pulse', Mockery::any(), Mockery::any())->andReturn(null);
    });

    $component = Livewire::test(UserUpdates::class)
        ->call('loadFeeds')
        ->call('refreshIntelligenceSummary')
        ->assertSee($email->subject)
        ->assertDontSeeHtml('wire:poll.')
        ->assertDontSee('No recommendations yet.');

    expect($component->instance()->spotlight)->toBe([])
        ->and($component->instance()->watchlist)->not->toBeEmpty();
});

it('refreshes Watchlist on updates.sync.completed event and ignores zero-update or other-user syncs', function () {
    $this->user->setPreference('home_feed', ['pulse' => true, 'spotlight' => false]);

    $source = Source::factory()->create(['source_name' => 'Watched Feed']);
    UserSourceSetting::create([
        'user_id' => $this->user->id,
        'source_id' => $source->id,
        'status' => 'active',
        'watchlist_type' => 'high',
    ]);

    $component = Livewire::test(UserUpdates::class)
        ->call('loadFeeds');

    expect($component->instance()->watchlist)->toBe([]);

    $newEmail = ExtractedEmail::factory()->create([
        'user_id' => $this->user->id,
        'source_id' => $source->id,
        'subject' => 'Arrived During Sync',
        'sent_at' => now()->subMinute(),
        'read_at' => null,
    ]);

    // Different userId -> ignored
    $component->dispatch('updates.sync.completed', userId: $this->user->id + 999, stats: ['new_updates' => 1], affectedSourceIds: [$source->id]);
    expect($component->instance()->watchlist)->toBe([]);

    // new_updates = 0 -> ignored
    $component->dispatch('updates.sync.completed', userId: $this->user->id, stats: ['new_updates' => 0], affectedSourceIds: [$source->id]);
    expect($component->instance()->watchlist)->toBe([]);

    // Valid sync event -> refreshes Watchlist
    $component->dispatch('updates.sync.completed', userId: $this->user->id, stats: ['new_updates' => 1], affectedSourceIds: [$source->id])
        ->assertSee($newEmail->subject);
});

it('updates Watchlist read state via refreshWatchlist while preserving navigation state', function () {
    $source = Source::factory()->create(['source_name' => 'Watched Feed']);
    UserSourceSetting::create([
        'user_id' => $this->user->id,
        'source_id' => $source->id,
        'status' => 'active',
        'watchlist_type' => 'high',
    ]);

    $email = ExtractedEmail::factory()->create([
        'user_id' => $this->user->id,
        'source_id' => $source->id,
        'sent_at' => now()->subMinutes(2),
        'read_at' => null,
    ]);

    $component = Livewire::test(UserUpdates::class)
        ->call('loadFeeds')
        ->set('navigationIds', [10, 20, 30])
        ->set('currentIndex', 1);

    expect($component->instance()->watchlist[0]['read_at'])->toBeNull();

    $email->update(['read_at' => now()]);

    $component->dispatch('business.update.status.changed');

    expect($component->instance()->watchlist[0]['read_at'])->not->toBeNull()
        ->and($component->instance()->navigationIds)->toBe([10, 20, 30])
        ->and($component->instance()->currentIndex)->toBe(1);
});

it('always shows Watchlist empty state even when hide_empty_watchlist is stored in preferences', function () {
    Livewire::test(UserUpdates::class)
        ->call('loadFeeds')
        ->assertSee('Watchlist')
        ->assertSee('All caught up')
        ->assertDontSee('hide for now');

    $this->user->setPreference('dashboard', ['hide_empty_watchlist' => true]);

    Livewire::test(UserUpdates::class)
        ->call('loadFeeds')
        ->assertSee('Watchlist')
        ->assertSee('All caught up');
});

it('respects WatchlistService rules for disabled sources, 5-minute read window, and burst grouping', function () {
    $service = app(WatchlistService::class);
    expect($service->getItems($this->user->id))->toBe([]);

    $service->clearCache($this->user->id);
    SpotlightEngine::clearCache($this->user->id);

    $active = Source::factory()->create(['source_name' => 'Active Watch']);
    UserSourceSetting::create([
        'user_id' => $this->user->id,
        'source_id' => $active->id,
        'status' => 'active',
        'watchlist_type' => 'high',
    ]);

    $disabled = Source::factory()->create(['source_name' => 'Disabled Watch']);
    UserSourceSetting::create([
        'user_id' => $this->user->id,
        'source_id' => $disabled->id,
        'status' => 'disabled',
        'watchlist_type' => 'high',
    ]);

    // Burst grouping uses fixed 6-hour UTC buckets; pin the clock mid-bucket so the
    // relative timestamps below never straddle a boundary (failed at 12:14 UTC).
    $this->travelTo(now()->setTime(15, 0));

    // 2 emails from active source within 6h -> grouped into a burst
    ExtractedEmail::factory()->count(2)->create([
        'user_id' => $this->user->id,
        'source_id' => $active->id,
        'sent_at' => now()->subMinutes(10),
        'read_at' => null,
    ]);

    // Read 2 minutes ago -> still within 5-min window
    $recentRead = ExtractedEmail::factory()->create([
        'user_id' => $this->user->id,
        'source_id' => $active->id,
        'subject' => 'Read Recently',
        'sent_at' => now()->subMinutes(20),
        'read_at' => now()->subMinutes(2),
    ]);

    // Read 10 minutes ago -> outside 5-min window
    $oldRead = ExtractedEmail::factory()->create([
        'user_id' => $this->user->id,
        'source_id' => $active->id,
        'subject' => 'Read Long Ago',
        'sent_at' => now()->subMinutes(30),
        'read_at' => now()->subMinutes(10),
    ]);

    // Disabled source -> excluded
    ExtractedEmail::factory()->create([
        'user_id' => $this->user->id,
        'source_id' => $disabled->id,
        'subject' => 'Disabled Watch Mail',
        'sent_at' => now()->subMinutes(5),
        'read_at' => null,
    ]);

    $items = $service->getItems($this->user->id);

    expect($items)->toHaveCount(1)
        ->and($items[0]['type'])->toBe('burst')
        ->and(collect($items[0]['items'])->pluck('id')->all())->toContain($recentRead->id)
        ->and(collect($items[0]['items'])->pluck('id')->all())->not->toContain($oldRead->id);
});

it('clears WatchlistService cache on markAllAsRead, GlobalMarkReadHandler, and toggleWatchlist', function () {
    $source = Source::factory()->create();
    UserSourceSetting::create([
        'user_id' => $this->user->id,
        'source_id' => $source->id,
        'status' => 'active',
        'watchlist_type' => 'high',
    ]);

    ExtractedEmail::factory()->create([
        'user_id' => $this->user->id,
        'source_id' => $source->id,
        'read_at' => null,
        'sent_at' => now()->subMinute(),
    ]);

    WatchlistCache::remember($this->user->id, fn () => ['stale']);
    Livewire::test(UserUpdates::class)->call('markAllAsRead');
    expect(WatchlistCache::remember($this->user->id, fn () => ['fresh']))->not->toBe(['stale']);

    ExtractedEmail::factory()->create([
        'user_id' => $this->user->id,
        'source_id' => $source->id,
        'read_at' => null,
        'sent_at' => now()->subMinute(),
    ]);

    WatchlistCache::remember($this->user->id, fn () => ['stale']);
    Livewire::test(GlobalMarkReadHandler::class)->call('markAsRead', $source->id);
    expect(WatchlistCache::remember($this->user->id, fn () => ['fresh']))->toBe(['fresh']);

    WatchlistCache::remember($this->user->id, fn () => ['stale']);
    app(UserSourceSettingService::class)->toggleWatchlist($this->user->id, $source->id);
    expect(WatchlistCache::remember($this->user->id, fn () => ['fresh']))->toBe(['fresh']);
});

it('respects learning period across home_feed toggle combinations', function () {
    Integration::create([
        'user_id' => $this->user->id,
        'provider' => 'gmail',
        'status' => 'connected',
        'created_at' => now()->subHours(6),
    ]);

    // Learning period + Spotlight on + Pulse on -> learning placeholder shown, Pulse hidden
    Livewire::test(UserUpdates::class)
        ->call('loadFeeds')
        ->assertSee('Spotlight starts')
        ->assertDontSeeLivewire('pulse.pulse-feed');

    // Learning period + Pulse on + Spotlight off -> neither learning placeholder nor Pulse shown
    $this->user->setPreference('home_feed', ['pulse' => true, 'spotlight' => false]);

    Livewire::test(UserUpdates::class)
        ->call('loadFeeds')
        ->assertDontSee('Spotlight starts')
        ->assertDontSeeLivewire('pulse.pulse-feed');

    // Learning period + Pulse off + Spotlight off -> both hidden
    $this->user->setPreference('home_feed', ['pulse' => false, 'spotlight' => false]);

    Livewire::test(UserUpdates::class)
        ->call('loadFeeds')
        ->assertDontSee('Spotlight starts')
        ->assertDontSeeLivewire('pulse.pulse-feed');
});

it('persists home_feed switches in settings without clobbering concurrent changes and dispatches home-feed-updated', function () {
    $tabB = Livewire::test(AsideSettings::class);

    // Simulate another tab turning Pulse off while Tab B is open
    $this->user->setPreference('home_feed', ['pulse' => false, 'spotlight' => true]);

    $tabB->call('toggleSpotlight')
        ->assertDispatched('home-feed-updated');

    $fresh = $this->user->fresh();

    expect($fresh->showsPulse())->toBeFalse()
        ->and($fresh->showsSpotlight())->toBeFalse()
        ->and($fresh->preferences['appearance'])->toBe(['show_background' => false]);

    $this->mock(ReconEngine::class, function ($mock) {
        $mock->shouldNotReceive('runModule')->with('spotlight', Mockery::any(), Mockery::any());
        $mock->shouldReceive('runModule')->with('pulse', Mockery::any(), Mockery::any())->andReturn(null);
    });

    Livewire::test(UserUpdates::class)
        ->dispatch('home-feed-updated')
        ->assertDontSeeLivewire('pulse.pulse-feed')
        ->assertDontSeeHtml('wire:poll.');
});
