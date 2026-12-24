<?php

declare(strict_types=1);

use App\Cache\FeedSnapshotCache;
use App\Domain\Updates\SpotlightEngine;
use App\Domain\Updates\UpdateScorer;
use App\Enums\SourceType;
use App\Livewire\Pulse\PulseFeed;
use App\Livewire\UserUpdates;
use App\Models\ExtractedEmail;
use App\Models\PulseEvent;
use App\Models\Source;
use App\Models\User;
use App\Models\UserSourceSetting;
use App\Recon\Modules\PulseModule;
use App\Recon\ReconEngine;
use App\Services\Pulse\PulseEngine;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Once;
use Livewire\Livewire;

function homeEmptyResetPulseSingletons(): void
{
    app()->forgetInstance(PulseEngine::class);
    app()->forgetInstance(PulseModule::class);
    app()->forgetInstance(ReconEngine::class);
}

function homeEmptySeedPulseEvent(
    User $user,
    Source $source,
    string $key,
    string $message,
    Carbon $shownAt,
    string $status = 'unread',
    ?Carbon $actedAt = null,
    ?Carbon $dismissedAt = null,
): PulseEvent {
    $id = "p:{$key}:{$source->id}";

    return PulseEvent::create([
        'user_id' => $user->id,
        'insight_key' => $key,
        'source_id' => $source->id,
        'status' => $status,
        'shown_at' => $shownAt,
        'acted_at' => $actedAt,
        'dismissed_at' => $dismissedAt,
        'payload' => [
            'id' => $id,
            'type' => 'pulse.insight',
            'message' => $message,
            'is_read' => $status === 'read',
            'is_dismissible' => true,
            'display_mode' => 'notice',
            'meta' => [
                'description' => 'Unusual activity this week.',
                'pulse_key' => $key,
                'source_id' => $source->id,
            ],
            'ui_config' => [
                'style' => 'intelligence',
                'icon' => 'lightning',
            ],
            'ui_actions' => [],
        ],
    ]);
}

function homeEmptyMockHighUpdateScorer(): void
{
    $scorerMock = Mockery::mock(UpdateScorer::class);
    $scorerMock->shouldReceive('score')
        ->andReturn([
            'ranking' => 92,
            'label' => 92,
            'has_spike' => false,
            'source_age_hours' => 240,
        ]);
    app()->instance(UpdateScorer::class, $scorerMock);
}

/**
 * Extracts individual update items from Spotlight entries (handling both
 * single update items and grouped burst items).
 *
 * @param  array<int, array<string, mixed>>  $spotlightItems
 * @return array<int, array<string, mixed>>
 */
function homeEmptyFlattenSpotlightUpdates(array $spotlightItems): array
{
    $updates = [];

    foreach ($spotlightItems as $item) {
        if (($item['type'] ?? null) === 'burst' && is_array($item['items'] ?? null)) {
            foreach ($item['items'] as $nested) {
                $updates[] = $nested;
            }
        } else {
            $updates[] = $item;
        }
    }

    return $updates;
}

beforeEach(function () {
    Cache::flush();
    config([
        'pulse.debug' => false,
        'pulse.providers' => [],
        'pulse.lifetimes.default' => 48,
        'pulse.lifetimes.read_grace_period_hours' => 12,
        'pulse.lifetimes.max_read_items' => 5,
    ]);
    homeEmptyResetPulseSingletons();
});

it('shows Spotlight variant 1 when generated empty, without a hide-for-now action, even if hide_empty_spotlight is stored', function () {
    $user = User::factory()->create([
        'created_at' => now()->subDays(60),
        'preferences' => [
            'home_feed' => ['pulse' => false, 'spotlight' => true],
            'dashboard' => ['hide_empty_spotlight' => true, 'hide_empty_watchlist' => true],
        ],
    ]);

    Livewire::actingAs($user)
        ->test(UserUpdates::class)
        ->call('loadFeeds')
        ->assertSet('spotlight', [])
        ->assertSeeText('Spotlight')
        ->assertSee('No recommendations yet.')
        ->assertDontSee('hide for now')
        ->assertDontSeeHtml('wire:click="hideEmptySpotlight"');
});

it('walks Spotlight from cards to read all (variant 2) to new card visible again', function () {
    $this->travelTo(now()->setTime(17, 0));

    $user = User::factory()->create([
        'created_at' => now()->subDays(60),
        'preferences' => [
            'home_feed' => ['pulse' => false, 'spotlight' => true],
            'dashboard' => ['hide_empty_watchlist' => true],
        ],
    ]);

    $sources = Source::factory()->count(2)->create([
        'source_type' => SourceType::Email,
        'created_at' => now()->subDays(10),
    ]);

    foreach ($sources as $sourceIndex => $source) {
        UserSourceSetting::factory()->create([
            'user_id' => $user->id,
            'source_id' => $source->id,
            'status' => 'active',
            'watchlist_type' => null,
            'created_at' => now()->subDays(10),
        ]);

        // 8 unread emails per source = 16 unread (> 14 threshold), yielding 2 Spotlight cards.
        for ($i = 0; $i < 8; $i++) {
            ExtractedEmail::factory()->create([
                'user_id' => $user->id,
                'source_id' => $source->id,
                'subject' => "Featured Update {$sourceIndex}-{$i}",
                'sent_at' => now()->subHours(25 + ($sourceIndex * 8) + $i),
                'read_at' => null,
            ]);
        }
    }

    // Unread emails older than 30 days: they keep the unread count above the Spotlight threshold
    // but are never Spotlight candidates, so the list can run out of picks.
    $oldSource = Source::factory()->create([
        'source_name' => 'Old Unread Source',
        'source_type' => SourceType::Email,
        'created_at' => now()->subDays(90),
    ]);
    UserSourceSetting::factory()->create([
        'user_id' => $user->id,
        'source_id' => $oldSource->id,
        'status' => 'active',
        'watchlist_type' => null,
        'created_at' => now()->subDays(90),
    ]);
    for ($i = 0; $i < 15; $i++) {
        ExtractedEmail::factory()->create([
            'user_id' => $user->id,
            'source_id' => $oldSource->id,
            'subject' => "Old Unread {$i}",
            'sent_at' => now()->subDays(40)->subMinutes($i),
            'read_at' => null,
        ]);
    }

    homeEmptyMockHighUpdateScorer();

    // 1. Spotlight has cards.
    $initial = Livewire::actingAs($user)
        ->test(UserUpdates::class)
        ->call('loadFeeds');

    $spotlightItems = $initial->get('spotlight');
    $flattenedUpdates = homeEmptyFlattenSpotlightUpdates($spotlightItems);
    $spotlightIds = array_values(array_filter(array_column($flattenedUpdates, 'id')));

    expect($spotlightIds)->not->toBeEmpty();

    $initial->assertSeeText('Spotlight')
        ->assertSee($flattenedUpdates[0]['subject'])
        ->assertDontSee('No recommendations yet.');

    // 2. User reads all Spotlight cards -> variant 2 ("All caught up") without "hide for now".
    // The feed ran out of picks: every eligible email from the two sources is read.
    ExtractedEmail::whereIn('source_id', $sources->pluck('id'))->update(['read_at' => now()]);
    Once::flush();

    Livewire::actingAs($user->fresh())
        ->test(UserUpdates::class)
        ->call('loadFeeds')
        ->assertSet('spotlight', [])
        ->assertSeeText('Spotlight')
        ->assertSee('All caught up')
        ->assertDontSee('No recommendations yet.')
        ->assertDontSee('hide for now')
        ->assertDontSeeHtml('wire:click="hideEmptySpotlight"');

    // 3. New Spotlight cards arrive -> Spotlight shows cards again.
    $freshSource = Source::factory()->create([
        'source_name' => 'Fresh Arrival Source',
        'source_type' => SourceType::Email,
        'created_at' => now()->subDays(10),
    ]);

    UserSourceSetting::factory()->create([
        'user_id' => $user->id,
        'source_id' => $freshSource->id,
        'status' => 'active',
        'watchlist_type' => null,
        'created_at' => now()->subDays(10),
    ]);

    for ($i = 0; $i < 16; $i++) {
        ExtractedEmail::factory()->create([
            'user_id' => $user->id,
            'source_id' => $freshSource->id,
            'subject' => "Fresh Arrival {$i}",
            'sent_at' => now()->subHours(25 + $i),
            'read_at' => null,
        ]);
    }

    SpotlightEngine::clearCache($user->id);
    // A read-through Spotlight stays "all caught up" until its snapshot expires.
    $this->travel(config('feed.snapshot_ttl_hours', 6) * 60 + 1)->minutes();

    $reappeared = Livewire::actingAs($user->fresh())
        ->test(UserUpdates::class)
        ->call('loadFeeds');

    $reappearedItems = $reappeared->get('spotlight');
    $reappearedUpdates = homeEmptyFlattenSpotlightUpdates($reappearedItems);

    expect($reappearedUpdates)->not->toBeEmpty();

    $reappeared->assertSeeText('Spotlight')
        ->assertSee($reappearedUpdates[0]['subject'])
        ->assertDontSee('No recommendations yet.');
});

it('treats a stored empty Spotlight list that never showed anything as variant 1', function () {
    $user = User::factory()->create([
        'created_at' => now()->subDays(60),
        'preferences' => [
            'home_feed' => ['pulse' => false, 'spotlight' => true],
            'dashboard' => ['hide_empty_watchlist' => true],
        ],
    ]);

    FeedSnapshotCache::put($user->id, [
        'shown' => [],
        'pending' => [],
        'seen' => [],
        'hidden' => [],
        'generated_at' => now()->toIso8601String(),
    ], 'spotlight');

    Livewire::actingAs($user)
        ->test(UserUpdates::class)
        ->call('loadFeeds')
        ->assertSet('spotlight', [])
        ->assertSeeText('Spotlight')
        ->assertSee('No recommendations yet.')
        ->assertDontSee('hide for now')
        ->assertDontSeeHtml('wire:click="hideEmptySpotlight"');
});

it('shows Pulse variant 1 when there are no Pulse events, without a hide-for-now action, even if hide_empty_pulse is stored', function () {
    $user = User::factory()->create([
        'created_at' => now()->subDays(30),
        'preferences' => [
            'home_feed' => ['pulse' => true, 'spotlight' => false],
            'dashboard' => ['hide_empty_pulse' => true, 'hide_empty_watchlist' => true],
        ],
    ]);

    Livewire::actingAs($user)
        ->test(UserUpdates::class)
        ->call('loadFeeds')
        ->assertSeeText('Pulse')
        ->assertSeeLivewire('pulse.pulse-feed')
        ->assertSee('No recommendations yet.')
        ->assertDontSee('hide for now');

    Livewire::actingAs($user)
        ->test(PulseFeed::class)
        ->assertSee('No recommendations yet.')
        ->assertDontSee('All caught up')
        ->assertDontSee('hide for now');
});

it('walks Pulse from events to dismiss all (variant 2) to new event visible again', function () {
    $user = User::factory()->create([
        'created_at' => now()->subDays(30),
        'preferences' => [
            'home_feed' => ['pulse' => true, 'spotlight' => false],
            'dashboard' => ['hide_empty_watchlist' => true],
        ],
    ]);

    $sources = Source::factory()->count(3)->create();

    $firstEvent = homeEmptySeedPulseEvent(
        user: $user,
        source: $sources[0],
        key: 'volume_spike',
        message: 'Source Alpha sent more updates than usual.',
        shownAt: now()->subMinutes(20),
    );
    $secondEvent = homeEmptySeedPulseEvent(
        user: $user,
        source: $sources[1],
        key: 'volume_spike',
        message: 'Source Beta sent more updates than usual.',
        shownAt: now()->subMinutes(10),
    );

    // 1. Pulse has cards.
    Livewire::actingAs($user)
        ->test(UserUpdates::class)
        ->call('loadFeeds')
        ->assertSeeText('Pulse')
        ->assertSeeLivewire('pulse.pulse-feed')
        ->assertSee('Source Alpha sent more updates than usual.')
        ->assertSee('Source Beta sent more updates than usual.')
        ->assertDontSee('No recommendations yet.');

    $pulse = Livewire::actingAs($user)
        ->test(PulseFeed::class)
        ->assertSee('Source Alpha sent more updates than usual.')
        ->assertSee('Source Beta sent more updates than usual.')
        ->assertDontSee('No recommendations yet.')
        ->assertDontSee('All caught up');

    // 2. Dismiss all cards -> variant 2 ("All caught up") without "hide for now".
    $pulse->call('handlePulseAction', "p:volume_spike:{$sources[0]->id}", -1)
        ->assertDontSee('Source Alpha sent more updates than usual.')
        ->assertSee('Source Beta sent more updates than usual.')
        ->assertDontSee('All caught up')
        ->assertDontSee('No recommendations yet.');

    $pulse->call('handlePulseAction', "p:volume_spike:{$sources[1]->id}", -1)
        ->assertDontSee('Source Alpha sent more updates than usual.')
        ->assertDontSee('Source Beta sent more updates than usual.')
        ->assertSee('All caught up')
        ->assertDontSee('No recommendations yet.')
        ->assertDontSee('hide for now');

    expect($firstEvent->fresh()->status)->toBe('dismissed')
        ->and($secondEvent->fresh()->status)->toBe('dismissed');

    // Fresh reload still sees variant 2 because the dismissed events fall within the Pulse window.
    Livewire::actingAs($user->fresh())
        ->test(PulseFeed::class)
        ->assertSee('All caught up')
        ->assertDontSee('No recommendations yet.')
        ->assertDontSee('hide for now');

    // 3. New Pulse event arrives -> Pulse shows the new event.
    homeEmptySeedPulseEvent(
        user: $user,
        source: $sources[2],
        key: 'volume_spike',
        message: 'Source Gamma just surged today.',
        shownAt: now()->subMinute(),
    );

    Livewire::actingAs($user->fresh())
        ->test(UserUpdates::class)
        ->call('loadFeeds')
        ->assertSeeText('Pulse')
        ->assertSeeLivewire('pulse.pulse-feed')
        ->assertSee('Source Gamma just surged today.')
        ->assertDontSee('No recommendations yet.');

    Livewire::actingAs($user->fresh())
        ->test(PulseFeed::class)
        ->assertSee('Source Gamma just surged today.')
        ->assertDontSee('All caught up')
        ->assertDontSee('No recommendations yet.');
});
