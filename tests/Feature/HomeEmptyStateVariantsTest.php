<?php

declare(strict_types=1);

use App\Cache\SpotlightSnapshotCache;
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
use Livewire\Features\SupportTesting\Testable;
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

/**
 * Triggers the "hide for now" button wired in Pulse's empty state without
 * coupling to whether the action lives on PulseFeed or UserUpdates.
 */
function homeEmptyTriggerHidePulse(Testable $pulseComponent, Testable $homeComponent): void
{
    $html = $pulseComponent->html();
    $matched = preg_match(
        '/<button\b[^>]*wire:click(?:\.[a-z0-9_-]+)*="([^"]+)"[^>]*>.*?hide for now.*?<\/button>/is',
        $html,
        $matches
    );

    expect($matched)->toBe(1, 'Expected a "hide for now" button with wire:click in Pulse empty state.');

    $rawAction = trim($matches[1]);

    if (preg_match('/^\$dispatch\(\s*[\'"]([^\'"]+)[\'"]\s*\)$/', $rawAction, $dispatchMatch) === 1) {
        $homeComponent->dispatch($dispatchMatch[1]);

        return;
    }

    $action = (string) preg_replace('/\([^)]*\)$/', '', $rawAction);

    if (str_starts_with($action, '$parent.')) {
        $homeComponent->call(substr($action, strlen('$parent.')));

        return;
    }

    $pulseComponent->call($action);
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

it('shows Spotlight variant 1 when generated empty, with a hide-for-now action', function () {
    $user = User::factory()->create([
        'created_at' => now()->subDays(60),
        'preferences' => [
            'home_feed' => ['pulse' => false, 'spotlight' => true],
            'dashboard' => ['hide_empty_watchlist' => true],
        ],
    ]);

    $component = Livewire::actingAs($user)
        ->test(UserUpdates::class)
        ->call('loadFeeds')
        ->assertSet('spotlight', [])
        ->assertSeeText('Spotlight')
        ->assertSee('No personalized recommendations right now.')
        ->assertDontSee('Nothing new.')
        ->assertSee('hide for now')
        ->assertSeeHtml('wire:click="hideEmptySpotlight"');

    $component->call('hideEmptySpotlight')
        ->assertDontSeeText('Spotlight')
        ->assertDontSee('No personalized recommendations right now.')
        ->assertDontSee('hide for now')
        ->assertDontSeeHtml('wire:click="hideEmptySpotlight"');

    expect($user->fresh()->preferences['dashboard']['hide_empty_spotlight'] ?? false)->toBeTrue();
});

it('walks Spotlight from cards to read all (variant 2) to hide-for-now to hidden to new card visible again', function () {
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
        ->assertDontSee('No personalized recommendations right now.')
        ->assertDontSee('Nothing new.');

    // 2. User reads all Spotlight cards -> variant 2 ("Nothing new." + "hide for now").
    ExtractedEmail::whereIn('id', $spotlightIds)->update(['read_at' => now()]);
    Once::flush();

    $afterReadAll = Livewire::actingAs($user->fresh())
        ->test(UserUpdates::class)
        ->call('loadFeeds')
        ->assertSet('spotlight', [])
        ->assertSeeText('Spotlight')
        ->assertSee('Nothing new.')
        ->assertDontSee('No personalized recommendations right now.')
        ->assertSee('hide for now')
        ->assertSeeHtml('wire:click="hideEmptySpotlight"');

    // 3. User clicks "hide for now" -> whole Spotlight section is hidden and stays hidden on reload.
    $afterReadAll->call('hideEmptySpotlight')
        ->assertDontSeeText('Spotlight')
        ->assertDontSee('Nothing new.')
        ->assertDontSee('No personalized recommendations right now.')
        ->assertDontSee('hide for now');

    expect($user->fresh()->preferences['dashboard']['hide_empty_spotlight'] ?? false)->toBeTrue();

    Livewire::actingAs($user->fresh())
        ->test(UserUpdates::class)
        ->call('loadFeeds')
        ->assertSet('spotlight', [])
        ->assertDontSeeText('Spotlight')
        ->assertDontSee('Nothing new.')
        ->assertDontSee('No personalized recommendations right now.')
        ->assertDontSee('hide for now');

    // 4. New Spotlight cards arrive -> section becomes visible again even with hide_empty_spotlight set.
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

    $reappeared = Livewire::actingAs($user->fresh())
        ->test(UserUpdates::class)
        ->call('loadFeeds');

    $reappearedItems = $reappeared->get('spotlight');
    $reappearedUpdates = homeEmptyFlattenSpotlightUpdates($reappearedItems);

    expect($reappearedUpdates)->not->toBeEmpty();

    $reappeared->assertSeeText('Spotlight')
        ->assertSee($reappearedUpdates[0]['subject'])
        ->assertDontSee('Nothing new.')
        ->assertDontSee('No personalized recommendations right now.');
});

it('treats an old Spotlight snapshot without the new initial-count field as variant 1', function () {
    $user = User::factory()->create([
        'created_at' => now()->subDays(60),
        'preferences' => [
            'home_feed' => ['pulse' => false, 'spotlight' => true],
            'dashboard' => ['hide_empty_watchlist' => true],
        ],
    ]);

    SpotlightSnapshotCache::put($user->id, [
        'items' => [],
        'ids' => [],
        'generated_at' => now()->toIso8601String(),
    ]);

    Livewire::actingAs($user)
        ->test(UserUpdates::class)
        ->call('loadFeeds')
        ->assertSet('spotlight', [])
        ->assertSeeText('Spotlight')
        ->assertSee('No personalized recommendations right now.')
        ->assertDontSee('Nothing new.')
        ->assertSee('hide for now')
        ->assertSeeHtml('wire:click="hideEmptySpotlight"');
});

it('shows Pulse variant 1 when there are no Pulse events, with a hide-for-now action', function () {
    $user = User::factory()->create([
        'created_at' => now()->subDays(30),
        'preferences' => [
            'home_feed' => ['pulse' => true, 'spotlight' => false],
            'dashboard' => ['hide_empty_watchlist' => true],
        ],
    ]);

    Livewire::actingAs($user)
        ->test(UserUpdates::class)
        ->call('loadFeeds')
        ->assertSeeText('Pulse')
        ->assertSeeLivewire('pulse.pulse-feed')
        ->assertSee('No personalized recommendations right now.')
        ->assertDontSee('Nothing new.')
        ->assertSee('hide for now');
});

it('walks Pulse from events to dismiss all (variant 2) to hide-for-now to hidden to new event visible again', function () {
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
    $home = Livewire::actingAs($user)
        ->test(UserUpdates::class)
        ->call('loadFeeds')
        ->assertSeeText('Pulse')
        ->assertSeeLivewire('pulse.pulse-feed')
        ->assertSee('Source Alpha sent more updates than usual.')
        ->assertSee('Source Beta sent more updates than usual.')
        ->assertDontSee('No personalized recommendations right now.')
        ->assertDontSee('Nothing new.');

    $pulse = Livewire::actingAs($user)
        ->test(PulseFeed::class)
        ->assertSee('Source Alpha sent more updates than usual.')
        ->assertSee('Source Beta sent more updates than usual.')
        ->assertDontSee('No personalized recommendations right now.')
        ->assertDontSee('Nothing new.');

    // 2. Dismiss all cards -> variant 2 ("Nothing new." + "hide for now").
    $pulse->call('handlePulseAction', "p:volume_spike:{$sources[0]->id}", -1)
        ->assertDontSee('Source Alpha sent more updates than usual.')
        ->assertSee('Source Beta sent more updates than usual.')
        ->assertDontSee('Nothing new.')
        ->assertDontSee('No personalized recommendations right now.');

    $pulse->call('handlePulseAction', "p:volume_spike:{$sources[1]->id}", -1)
        ->assertDontSee('Source Alpha sent more updates than usual.')
        ->assertDontSee('Source Beta sent more updates than usual.')
        ->assertSee('Nothing new.')
        ->assertDontSee('No personalized recommendations right now.')
        ->assertSee('hide for now');

    expect($firstEvent->fresh()->status)->toBe('dismissed')
        ->and($secondEvent->fresh()->status)->toBe('dismissed');

    // Fresh reload still sees variant 2 because the dismissed events fall within the Pulse window.
    $reloadedPulse = Livewire::actingAs($user->fresh())
        ->test(PulseFeed::class)
        ->assertSee('Nothing new.')
        ->assertDontSee('No personalized recommendations right now.')
        ->assertSee('hide for now');

    // 3. Hide for now -> preference persisted and whole Pulse section hidden on reload.
    homeEmptyTriggerHidePulse($reloadedPulse, $home);

    expect($user->fresh()->preferences['dashboard']['hide_empty_pulse'] ?? false)->toBeTrue();

    Livewire::actingAs($user->fresh())
        ->test(UserUpdates::class)
        ->call('loadFeeds')
        ->assertDontSeeText('Pulse')
        ->assertDontSee('Nothing new.')
        ->assertDontSee('No personalized recommendations right now.')
        ->assertDontSee('hide for now');

    // 4. New Pulse event arrives -> section becomes visible again even with hide_empty_pulse set.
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
        ->assertDontSee('Nothing new.')
        ->assertDontSee('No personalized recommendations right now.');
});
