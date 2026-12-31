<?php

declare(strict_types=1);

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

function homeAlwaysVisibleHeadingAt(string $html, string $title): int|false
{
    return preg_match('/data-flux-heading[^>]*>(?:\s|<!--.*?-->)*'.preg_quote($title, '/').'\s*</', $html, $m, PREG_OFFSET_CAPTURE) ? $m[0][1] : false;
}

function homeAlwaysVisibleResetPulseSingletons(): void
{
    app()->forgetInstance(PulseEngine::class);
    app()->forgetInstance(PulseModule::class);
    app()->forgetInstance(ReconEngine::class);
}

function homeAlwaysVisibleSeedPulseEvent(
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

function homeAlwaysVisibleMockHighUpdateScorer(): void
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
function homeAlwaysVisibleFlattenSpotlightUpdates(array $spotlightItems): array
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
    Once::flush();
    config([
        'pulse.debug' => false,
        'pulse.providers' => [],
        'pulse.lifetimes.default' => 48,
        'pulse.lifetimes.read_grace_period_hours' => 12,
        'pulse.lifetimes.max_read_items' => 5,
    ]);
    homeAlwaysVisibleResetPulseSingletons();
});

it('always shows Pulse, Spotlight and Watchlist empty states with no hide-for-now button', function () {
    $user = User::factory()->create([
        'created_at' => now()->subDays(60),
        'preferences' => [
            'home_feed' => ['pulse' => true, 'spotlight' => true],
        ],
    ]);

    $home = Livewire::actingAs($user)
        ->test(UserUpdates::class)
        ->call('loadFeeds')
        ->assertSet('spotlight', [])
        ->assertSet('watchlist', [])
        ->assertSeeText('Pulse')
        ->assertSeeLivewire('pulse.pulse-feed')
        ->assertSeeText('Spotlight')
        ->assertSeeText('Watchlist')
        ->assertSee('No recommendations yet.')
        ->assertSee('All caught up')
        ->assertDontSee('No personalized recommendations right now.')
        ->assertDontSee('Nothing new.')
        ->assertDontSee('Your watched sources are quiet right now.')
        ->assertDontSeeHtml('hideEmptyPulse')
        ->assertDontSeeHtml('hideEmptySpotlight')
        ->assertDontSeeHtml('hideEmptyWatchlist');

    expect(strtolower($home->html()))->not->toContain('hide for now');

    $pulse = Livewire::actingAs($user)
        ->test(PulseFeed::class)
        ->assertSee('No recommendations yet.')
        ->assertDontSee('No personalized recommendations right now.')
        ->assertDontSee('All caught up')
        ->assertDontSee('Nothing new.');

    expect(strtolower($pulse->html()))->not->toContain('hide for now');
});

it('ignores legacy dashboard hide_empty preferences and still shows all three empty sections', function () {
    $user = User::factory()->create([
        'created_at' => now()->subDays(60),
        'preferences' => [
            'home_feed' => ['pulse' => true, 'spotlight' => true],
            'dashboard' => [
                'hide_empty_pulse' => true,
                'hide_empty_spotlight' => true,
                'hide_empty_watchlist' => true,
            ],
        ],
    ]);

    $home = Livewire::actingAs($user)
        ->test(UserUpdates::class)
        ->call('loadFeeds')
        ->assertSet('spotlight', [])
        ->assertSet('watchlist', [])
        ->assertSeeText('Pulse')
        ->assertSeeLivewire('pulse.pulse-feed')
        ->assertSeeText('Spotlight')
        ->assertSeeText('Watchlist')
        ->assertSee('No recommendations yet.')
        ->assertSee('All caught up')
        ->assertDontSee('No personalized recommendations right now.')
        ->assertDontSee('Nothing new.')
        ->assertDontSee('Your watched sources are quiet right now.')
        ->assertDontSeeHtml('hideEmptyPulse')
        ->assertDontSeeHtml('hideEmptySpotlight')
        ->assertDontSeeHtml('hideEmptyWatchlist');

    expect(strtolower($home->html()))->not->toContain('hide for now');

    $pulse = Livewire::actingAs($user)
        ->test(PulseFeed::class)
        ->assertSee('No recommendations yet.')
        ->assertDontSee('No personalized recommendations right now.')
        ->assertDontSee('All caught up')
        ->assertDontSee('Nothing new.');

    expect(strtolower($pulse->html()))->not->toContain('hide for now');
});

it('removes hideEmptyPulse, hideEmptySpotlight and hideEmptyWatchlist actions from UserUpdates', function () {
    expect(method_exists(UserUpdates::class, 'hideEmptyPulse'))->toBeFalse()
        ->and(method_exists(UserUpdates::class, 'hideEmptySpotlight'))->toBeFalse()
        ->and(method_exists(UserUpdates::class, 'hideEmptyWatchlist'))->toBeFalse();
});

it('walks Pulse from items to dismissed empty state and back to items without hide-for-now', function () {
    $this->travelTo(now()->setTime(17, 0));

    $user = User::factory()->create([
        'created_at' => now()->subDays(30),
        'preferences' => [
            'home_feed' => ['pulse' => true, 'spotlight' => false],
            'dashboard' => ['hide_empty_pulse' => true],
        ],
    ]);

    $sources = Source::factory()->count(2)->create();

    homeAlwaysVisibleSeedPulseEvent(
        user: $user,
        source: $sources[0],
        key: 'volume_spike',
        message: 'Source Alpha sent more updates than usual.',
        shownAt: now()->subMinutes(15),
    );

    // 1. Pulse has an active insight.
    Livewire::actingAs($user)
        ->test(UserUpdates::class)
        ->call('loadFeeds')
        ->assertSeeText('Pulse')
        ->assertSeeLivewire('pulse.pulse-feed')
        ->assertSee('Source Alpha sent more updates than usual.')
        ->assertDontSee('Nothing new.')
        ->assertDontSee('No recommendations yet.');

    Livewire::actingAs($user)
        ->test(PulseFeed::class)
        ->assertSee('Source Alpha sent more updates than usual.')
        ->assertDontSee('All caught up')
        ->assertDontSee('Nothing new.')
        ->assertDontSee('No recommendations yet.');

    // 2. Dismiss the insight -> Pulse shows the "All caught up" empty state with no hide-for-now.
    $pulse = Livewire::actingAs($user)
        ->test(PulseFeed::class)
        ->assertSee('Source Alpha sent more updates than usual.')
        ->call('handlePulseAction', "p:volume_spike:{$sources[0]->id}", -1)
        ->assertDontSee('Source Alpha sent more updates than usual.')
        ->assertSee('All caught up')
        ->assertDontSee('Nothing new.')
        ->assertDontSee('No recommendations yet.');

    expect(strtolower($pulse->html()))->not->toContain('hide for now');

    Once::flush();

    $homeEmpty = Livewire::actingAs($user->fresh())
        ->test(UserUpdates::class)
        ->call('loadFeeds')
        ->assertSeeText('Pulse')
        ->assertSeeLivewire('pulse.pulse-feed')
        ->assertSee('All caught up')
        ->assertDontSee('Nothing new.')
        ->assertDontSee('No recommendations yet.');

    expect(strtolower($homeEmpty->html()))->not->toContain('hide for now');

    // 3. New Pulse insight arrives -> list shows again.
    homeAlwaysVisibleSeedPulseEvent(
        user: $user,
        source: $sources[1],
        key: 'volume_spike',
        message: 'Source Beta surged today.',
        shownAt: now()->subMinute(),
    );

    Once::flush();

    Livewire::actingAs($user->fresh())
        ->test(UserUpdates::class)
        ->call('loadFeeds')
        ->assertSeeText('Pulse')
        ->assertSeeLivewire('pulse.pulse-feed')
        ->assertSee('Source Beta surged today.')
        ->assertDontSee('Nothing new.')
        ->assertDontSee('No recommendations yet.');

    Livewire::actingAs($user->fresh())
        ->test(PulseFeed::class)
        ->assertSee('Source Beta surged today.')
        ->assertDontSee('All caught up')
        ->assertDontSee('Nothing new.')
        ->assertDontSee('No recommendations yet.');
});

it('walks Spotlight from items to read empty state and back to items without hide-for-now', function () {
    $this->travelTo(now()->setTime(17, 0));

    $user = User::factory()->create([
        'created_at' => now()->subDays(60),
        'preferences' => [
            'home_feed' => ['pulse' => false, 'spotlight' => true],
            'dashboard' => ['hide_empty_spotlight' => true],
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

        // 8 unread emails per source = 16 unread (> 14 threshold), yielding Spotlight cards.
        for ($i = 0; $i < 8; $i++) {
            ExtractedEmail::factory()->create([
                'user_id' => $user->id,
                'source_id' => $source->id,
                'subject' => "Spotlight Item {$sourceIndex}-{$i}",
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

    // Keep Watchlist non-empty so "All caught up" on the page comes strictly from Spotlight.
    $watchedSource = Source::factory()->create([
        'source_name' => 'Active Watchlist Source',
        'source_type' => SourceType::Email,
        'created_at' => now()->subDays(10),
    ]);

    UserSourceSetting::factory()->create([
        'user_id' => $user->id,
        'source_id' => $watchedSource->id,
        'status' => 'active',
        'watchlist_type' => 'high',
        'created_at' => now()->subDays(10),
    ]);

    ExtractedEmail::factory()->create([
        'user_id' => $user->id,
        'source_id' => $watchedSource->id,
        'subject' => 'Background Watchlist Item',
        'sent_at' => now()->subMinutes(10),
        'read_at' => null,
    ]);

    homeAlwaysVisibleMockHighUpdateScorer();

    // 1. Spotlight has items.
    $initial = Livewire::actingAs($user)
        ->test(UserUpdates::class)
        ->call('loadFeeds');

    $flattened = homeAlwaysVisibleFlattenSpotlightUpdates($initial->get('spotlight'));
    $spotlightIds = array_values(array_filter(array_column($flattened, 'id')));

    expect($spotlightIds)->not->toBeEmpty();

    $initial->assertSeeText('Spotlight')
        ->assertSee($flattened[0]['subject'])
        ->assertDontSee('All caught up')
        ->assertDontSee('Nothing new.')
        ->assertDontSee('No recommendations yet.');

    // 2. User reads all Spotlight items -> Spotlight shows "All caught up" with no hide-for-now.
    // The feed ran out of picks: every eligible email from the two sources is read.
    ExtractedEmail::whereIn('source_id', $sources->pluck('id'))->update(['read_at' => now()]);
    Once::flush();

    $afterRead = Livewire::actingAs($user->fresh())
        ->test(UserUpdates::class)
        ->call('loadFeeds')
        ->assertSet('spotlight', [])
        ->assertSeeText('Spotlight')
        ->assertSee('All caught up')
        ->assertDontSee('Nothing new.')
        ->assertDontSee('No recommendations yet.');

    expect(strtolower($afterRead->html()))->not->toContain('hide for now');

    // 3. New Spotlight items arrive -> list shows again.
    $freshSource = Source::factory()->create([
        'source_name' => 'Returning Spotlight Source',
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
            'subject' => "Returning Spotlight {$i}",
            'sent_at' => now()->subHours(25 + $i),
            'read_at' => null,
        ]);
    }

    SpotlightEngine::clearCache($user->id);
    // A read-through Spotlight stays "all caught up" until its snapshot expires.
    $this->travel(config('feed.snapshot_ttl_hours', 6) * 60 + 1)->minutes();
    Once::flush();

    $reappeared = Livewire::actingAs($user->fresh())
        ->test(UserUpdates::class)
        ->call('loadFeeds');

    $reappearedUpdates = homeAlwaysVisibleFlattenSpotlightUpdates($reappeared->get('spotlight'));

    expect($reappearedUpdates)->not->toBeEmpty();

    $reappeared->assertSeeText('Spotlight')
        ->assertSee($reappearedUpdates[0]['subject'])
        ->assertDontSee('All caught up')
        ->assertDontSee('Nothing new.')
        ->assertDontSee('No recommendations yet.');
});

it('walks Watchlist from items to empty state and back to items without hide-for-now', function () {
    $this->travelTo(now()->setTime(17, 0));

    $user = User::factory()->create([
        'created_at' => now()->subDays(60),
        'preferences' => [
            'home_feed' => ['pulse' => false, 'spotlight' => false],
            'dashboard' => ['hide_empty_watchlist' => true],
        ],
    ]);

    $source = Source::factory()->create([
        'source_name' => 'Watched Feed',
        'source_type' => SourceType::Email,
        'created_at' => now()->subDays(10),
    ]);

    UserSourceSetting::factory()->create([
        'user_id' => $user->id,
        'source_id' => $source->id,
        'status' => 'active',
        'watchlist_type' => 'high',
        'created_at' => now()->subDays(10),
    ]);

    $firstEmail = ExtractedEmail::factory()->create([
        'user_id' => $user->id,
        'source_id' => $source->id,
        'subject' => 'First Watchlist Item',
        'sent_at' => now()->subMinutes(15),
        'read_at' => null,
    ]);

    // 1. Watchlist has an unread item.
    $initial = Livewire::actingAs($user)
        ->test(UserUpdates::class)
        ->call('loadFeeds')
        ->assertSeeText('Watchlist')
        ->assertSee('First Watchlist Item')
        ->assertDontSee('All caught up')
        ->assertDontSee('Nothing new.')
        ->assertDontSee('Your watched sources are quiet right now.');

    expect($initial->get('watchlist'))->not->toBeEmpty();

    // 2. Item is removed -> Watchlist shows its "All caught up" empty state with no hide-for-now.
    $firstEmail->delete();
    Cache::flush();
    Once::flush();

    $empty = Livewire::actingAs($user->fresh())
        ->test(UserUpdates::class)
        ->call('loadFeeds')
        ->assertSet('watchlist', [])
        ->assertSeeText('Watchlist')
        ->assertSee('All caught up')
        ->assertDontSee('Nothing new.')
        ->assertDontSee('Your watched sources are quiet right now.');

    expect(strtolower($empty->html()))->not->toContain('hide for now');

    // 3. New unread item arrives -> Watchlist shows the list again.
    ExtractedEmail::factory()->create([
        'user_id' => $user->id,
        'source_id' => $source->id,
        'subject' => 'Returning Watchlist Item',
        'sent_at' => now()->subMinute(),
        'read_at' => null,
    ]);

    Cache::flush();
    Once::flush();

    $reappeared = Livewire::actingAs($user->fresh())
        ->test(UserUpdates::class)
        ->call('loadFeeds')
        ->assertSeeText('Watchlist')
        ->assertSee('Returning Watchlist Item')
        ->assertDontSee('All caught up')
        ->assertDontSee('Nothing new.')
        ->assertDontSee('Your watched sources are quiet right now.');

    expect($reappeared->get('watchlist'))->not->toBeEmpty();
});

it('puts each empty message next to its section title, not under the desert scene', function () {
    $user = User::factory()->create([
        'created_at' => now()->subDays(60),
        'preferences' => ['home_feed' => ['pulse' => true, 'spotlight' => true]],
    ]);

    $html = Livewire::actingAs($user)->test(UserUpdates::class)->call('loadFeeds')->html();

    // Title, then its message, then the scene: in Spotlight and in Watchlist.
    foreach (['Spotlight' => 'No recommendations yet.', 'Watchlist' => 'All caught up.'] as $title => $message) {
        $titleAt = homeAlwaysVisibleHeadingAt($html, $title);
        $messageAt = strpos($html, $message, $titleAt);
        $sceneAt = strpos($html, 'pulse-cactus', $titleAt);

        expect($titleAt)->not->toBeFalse()
            ->and($messageAt)->toBeGreaterThan($titleAt)
            ->and($sceneAt)->toBeGreaterThan($messageAt);
    }

    // The scene itself carries no message.
    $this->blade('<x-ui.section-empty />')
        ->assertDontSee('All caught up.')
        ->assertDontSee('No recommendations yet.');

    $pulse = Livewire::actingAs($user)->test(PulseFeed::class)->html();
    $pulseTitleAt = homeAlwaysVisibleHeadingAt($pulse, 'Pulse');
    $pulseMessageAt = strpos($pulse, 'No recommendations yet.');
    expect($pulseMessageAt)->toBeGreaterThan($pulseTitleAt)
        ->and(strpos($pulse, 'pulse-cactus'))->toBeGreaterThan($pulseMessageAt);
});
