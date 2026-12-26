<?php

declare(strict_types=1);

use App\Livewire\Pulse\PulseFeed;
use App\Models\PulseEvent;
use App\Models\Source;
use App\Models\User;
use App\Recon\DTO\ReconResult;
use App\Recon\Modules\PulseModule;
use App\Recon\ReconEngine;
use App\Services\NotificationService;
use App\Services\Pulse\Contracts\InsightProvider;
use App\Services\Pulse\DTO\Insight;
use App\Services\Pulse\DTO\PulseDataset;
use App\Services\Pulse\Enums\RationaleType;
use App\Services\Pulse\PulseActionService;
use App\Services\Pulse\PulseEngine;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Livewire\Livewire;

/**
 * Helper to create a stored PulseEvent with a realistic notice payload.
 */
function seedPulseEvent(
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
            'ui_actions' => [
                [
                    'type' => 'open_source',
                    'label' => 'View source',
                    'payload' => [
                        'source_id' => $source->id,
                    ],
                ],
            ],
        ],
    ]);
}

/**
 * One Pulse list load: rank the candidates, show the first few and commit that list
 * (records fresh insights, expires active events that did not make the cut).
 *
 * @return array<int, array<string, mixed>>
 */
function loadPulseNotices(User $user): array
{
    $service = app(NotificationService::class);
    $entries = $service->getPulseCandidates($user->id);
    $notices = array_column($entries, 'notice');
    $fresh = array_column(array_filter($entries, fn (array $entry) => $entry['fresh']), 'notice');

    $service->commitPulseList($user, array_column($notices, 'id'), $fresh);

    return $notices;
}

function resetPulseSingletons(): void
{
    app()->forgetInstance(PulseEngine::class);
    app()->forgetInstance(PulseModule::class);
    app()->forgetInstance(ReconEngine::class);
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
    resetPulseSingletons();
});

it('cuts six active unread events to four, expires the rest, never backfills on dismiss, and shows a genuinely new insight', function () {
    $user = User::factory()->create(['created_at' => now()->subDays(30)]);
    $sources = Source::factory()->count(7)->create();

    $events = [];
    for ($i = 0; $i < 6; $i++) {
        $events[$i] = seedPulseEvent(
            user: $user,
            source: $sources[$i],
            key: 'burst_activity',
            message: "Signal Card {$i}",
            shownAt: now()->subMinutes(10 + ($i * 5)),
        );
    }

    $notificationService = app(NotificationService::class);
    $actionService = app(PulseActionService::class);

    // 1. Six active unread events -> four notices; the two beyond the cut are expired.
    $firstLoad = loadPulseNotices($user);

    expect($firstLoad)->toHaveCount(4);

    $visibleIds = array_column($firstLoad, 'id');
    expect($visibleIds)->toBe([
        "p:burst_activity:{$sources[0]->id}",
        "p:burst_activity:{$sources[1]->id}",
        "p:burst_activity:{$sources[2]->id}",
        "p:burst_activity:{$sources[3]->id}",
    ]);

    expect($events[4]->fresh()->status)->toBe('expired')
        ->and($events[5]->fresh()->status)->toBe('expired');

    // 2. Dismiss one of the four -> next load returns three, not four; dismissed stays dismissed.
    $actionService->handle($user, 'burst_activity', 'dismiss', ['source_id' => $sources[0]->id]);

    $secondLoad = loadPulseNotices($user);

    expect($secondLoad)->toHaveCount(3)
        ->and(array_column($secondLoad, 'id'))->toBe([
            "p:burst_activity:{$sources[1]->id}",
            "p:burst_activity:{$sources[2]->id}",
            "p:burst_activity:{$sources[3]->id}",
        ])
        ->and($events[0]->fresh()->status)->toBe('dismissed');

    // 3. Dismiss the remaining three -> zero notices; all four dismissed events stay dismissed.
    foreach ([1, 2, 3] as $index) {
        $actionService->handle($user, 'burst_activity', 'dismiss', ['source_id' => $sources[$index]->id]);
    }

    $thirdLoad = loadPulseNotices($user);

    expect($thirdLoad)->toBeEmpty();

    foreach ([0, 1, 2, 3] as $index) {
        expect($events[$index]->fresh()->status)->toBe('dismissed');
    }

    // 4. A genuinely new insight in a later run -> it shows.
    $freshSource = $sources[6];
    $freshInsight = new Insight(
        key: 'comeback_source',
        score: 85,
        title: 'Comeback',
        description_key: 'pulse.comeback.default',
        rationale_key: 'pulse.comeback.rationale',
        description_meta: ['source' => $freshSource->source_name],
        rationale_meta: ['days' => 14],
        rationale_type: RationaleType::GENERIC,
        subjectType: 'source',
        hasSource: true,
        sourceName: $freshSource->source_name,
        sourceId: $freshSource->id,
        sourceSlug: $freshSource->slug,
    );

    $reconMock = $this->mock(ReconEngine::class);
    $reconMock->shouldReceive('runModule')
        ->with('pulse', Mockery::type(User::class), Mockery::any())
        ->once()
        ->andReturn(new ReconResult(
            module: 'pulse',
            signals: [$freshInsight],
            resolvedAt: now()->toIso8601String(),
        ));

    $fourthLoad = loadPulseNotices($user);

    expect($fourthLoad)->toHaveCount(1)
        ->and($fourthLoad[0]['id'])->toBe("p:comeback_source:{$freshSource->id}");

    // Dismissed events are still untouched.
    foreach ([0, 1, 2, 3] as $index) {
        expect($events[$index]->fresh()->status)->toBe('dismissed');
    }
});

it('expires read events beyond the cut and same-source skipped events while leaving dismissed events untouched', function () {
    $user = User::factory()->create(['created_at' => now()->subDays(30)]);
    $sources = Source::factory()->count(6)->create();

    // 4 visible unread events (sources 0..3)
    for ($i = 0; $i < 4; $i++) {
        seedPulseEvent(
            user: $user,
            source: $sources[$i],
            key: 'burst_activity',
            message: "Visible {$i}",
            shownAt: now()->subMinutes(10 + ($i * 2)),
        );
    }

    // A second active event for source 0 (skipped by one-card-per-source rule)
    $sameSourceSkipped = seedPulseEvent(
        user: $user,
        source: $sources[0],
        key: 'popular_today',
        message: 'Duplicate Source Event',
        shownAt: now()->subMinutes(11),
    );

    // A read event beyond the visible cut (source 4)
    $readBeyondCut = seedPulseEvent(
        user: $user,
        source: $sources[4],
        key: 'burst_activity',
        message: 'Read Beyond Cut',
        shownAt: now()->subMinutes(40),
        status: 'read',
        actedAt: now()->subMinutes(5),
    );

    // An already-dismissed event (source 5)
    $dismissed = seedPulseEvent(
        user: $user,
        source: $sources[5],
        key: 'burst_activity',
        message: 'Already Dismissed',
        shownAt: now()->subMinutes(50),
        status: 'dismissed',
        dismissedAt: now()->subMinutes(30),
    );

    $notices = loadPulseNotices($user);

    expect($notices)->toHaveCount(4)
        ->and($sameSourceSkipped->fresh()->status)->toBe('expired')
        ->and($readBeyondCut->fresh()->status)->toBe('expired')
        ->and($dismissed->fresh()->status)->toBe('dismissed');
});

it('walks the PulseFeed journey without backfilling on dismiss or reload and reaches the empty state', function () {
    $user = User::factory()->create(['created_at' => now()->subDays(30)]);
    $sources = Source::factory()->count(6)->create();

    for ($i = 0; $i < 6; $i++) {
        seedPulseEvent(
            user: $user,
            source: $sources[$i],
            key: 'burst_activity',
            message: "Feed Signal {$i}",
            shownAt: now()->subMinutes(10 + ($i * 5)),
        );
    }

    // Load -> 4 visible cards, 2 waiting cards absent.
    $component = Livewire::actingAs($user)
        ->test(PulseFeed::class)
        ->assertCount('pulseInsights', 4)
        ->assertSee('Feed Signal 0')
        ->assertSee('Feed Signal 1')
        ->assertSee('Feed Signal 2')
        ->assertSee('Feed Signal 3')
        ->assertDontSee('Feed Signal 4')
        ->assertDontSee('Feed Signal 5')
        ->assertDontSee('All caught up');

    // Dismiss one -> 3 cards.
    $component->call('handlePulseAction', "p:burst_activity:{$sources[0]->id}", -1)
        ->assertCount('pulseInsights', 3)
        ->assertDontSee('Feed Signal 0')
        ->assertDontSee('Feed Signal 4')
        ->assertDontSee('Feed Signal 5');

    // Reload via refreshPulse (as after a poll) -> still 3 cards.
    $component->call('refreshPulse')
        ->assertCount('pulseInsights', 3)
        ->assertSee('Feed Signal 1')
        ->assertSee('Feed Signal 2')
        ->assertSee('Feed Signal 3')
        ->assertDontSee('Feed Signal 4')
        ->assertDontSee('Feed Signal 5');

    // Remount component (as after coming back) -> still 3 cards.
    $reloaded = Livewire::actingAs($user)
        ->test(PulseFeed::class)
        ->assertCount('pulseInsights', 3)
        ->assertSee('Feed Signal 1')
        ->assertSee('Feed Signal 2')
        ->assertSee('Feed Signal 3')
        ->assertDontSee('Feed Signal 4')
        ->assertDontSee('Feed Signal 5');

    // Dismiss the rest -> empty state.
    $reloaded->call('handlePulseAction', "p:burst_activity:{$sources[1]->id}", -1)
        ->assertCount('pulseInsights', 2)
        ->assertDontSee('All caught up');

    $reloaded->call('handlePulseAction', "p:burst_activity:{$sources[2]->id}", -1)
        ->assertCount('pulseInsights', 1)
        ->assertDontSee('All caught up');

    $reloaded->call('handlePulseAction', "p:burst_activity:{$sources[3]->id}", -1)
        ->assertCount('pulseInsights', 0)
        ->assertSee('All caught up');

    // Reload after dismissing all -> still empty state.
    Livewire::actingAs($user)
        ->test(PulseFeed::class)
        ->assertCount('pulseInsights', 0)
        ->assertSee('All caught up');
});

it('does not backfill waiting cards when clicking open_source after dismissing cards in PulseFeed', function () {
    $user = User::factory()->create(['created_at' => now()->subDays(30)]);
    $sources = Source::factory()->count(6)->create();

    for ($i = 0; $i < 6; $i++) {
        seedPulseEvent(
            user: $user,
            source: $sources[$i],
            key: 'burst_activity',
            message: "Click Test Signal {$i}",
            shownAt: now()->subMinutes(10 + ($i * 5)),
        );
    }

    // Four visible cards and two waiting.
    $component = Livewire::actingAs($user)
        ->test(PulseFeed::class)
        ->assertCount('pulseInsights', 4)
        ->assertSee('Click Test Signal 0')
        ->assertSee('Click Test Signal 1')
        ->assertSee('Click Test Signal 2')
        ->assertSee('Click Test Signal 3')
        ->assertDontSee('Click Test Signal 4')
        ->assertDontSee('Click Test Signal 5');

    // Dismiss two of the visible four.
    $component->call('handlePulseAction', "p:burst_activity:{$sources[0]->id}", -1)
        ->assertCount('pulseInsights', 3);

    $component->call('handlePulseAction', "p:burst_activity:{$sources[1]->id}", -1)
        ->assertCount('pulseInsights', 2);

    // Click (action 0, open_source) on one of the remaining cards -> triggers loadPulseInsights().
    $component->call('handlePulseAction', "p:burst_activity:{$sources[2]->id}", 0)
        ->assertDispatched('ui.stack.push')
        ->assertCount('pulseInsights', 2)
        ->assertSee('Click Test Signal 2')
        ->assertSee('Click Test Signal 3')
        ->assertDontSee('Click Test Signal 0')
        ->assertDontSee('Click Test Signal 1')
        ->assertDontSee('Click Test Signal 4')
        ->assertDontSee('Click Test Signal 5');

    $remaining = collect($component->get('pulseInsights'))->keyBy('id');
    expect($remaining->keys()->all())->toEqualCanonicalizing([
        "p:burst_activity:{$sources[2]->id}",
        "p:burst_activity:{$sources[3]->id}",
    ])->and($remaining["p:burst_activity:{$sources[2]->id}"]['is_read'])->toBeTrue();
});

it('keeps expired cut events in cooldown so the next provider run after a dismiss does not re-record them as unread', function () {
    $user = User::factory()->create(['created_at' => now()->subDays(30)]);
    $sources = Source::factory()->count(6)->create();

    $events = [];
    for ($i = 0; $i < 6; $i++) {
        $events[$i] = seedPulseEvent(
            user: $user,
            source: $sources[$i],
            key: 'burst_activity',
            message: "Cooldown Signal {$i}",
            shownAt: now()->subMinutes(10 + ($i * 5)),
        );
    }

    // First load cuts events 4 and 5 to expired.
    $notificationService = app(NotificationService::class);
    $initial = loadPulseNotices($user);

    expect($initial)->toHaveCount(4)
        ->and($events[4]->fresh()->status)->toBe('expired')
        ->and($events[5]->fresh()->status)->toBe('expired');

    // Dismiss one visible card (clears PulseEngine caches).
    app(PulseActionService::class)->handle($user, 'burst_activity', 'dismiss', [
        'source_id' => $sources[0]->id,
    ]);

    // Register a provider that tries to re-emit the expired insight for source 4.
    $expiredSource = $sources[4];
    $provider = new class($expiredSource) implements InsightProvider
    {
        public function __construct(private Source $source) {}

        public function evaluate(User $user, PulseDataset $dataset): ?Insight
        {
            return new Insight(
                key: 'burst_activity',
                score: 90,
                title: 'Activity Spike',
                description_key: 'pulse.activity.burst',
                rationale_key: 'pulse.activity.rationale.generic',
                description_meta: ['source' => $this->source->source_name],
                rationale_type: RationaleType::GENERIC,
                subjectType: 'source',
                hasSource: true,
                sourceName: $this->source->source_name,
                sourceId: $this->source->id,
                sourceSlug: $this->source->slug,
            );
        }
    };

    $providerBinding = 'test.pulse.expired_cooldown_provider';
    app()->instance($providerBinding, $provider);
    config(['pulse.providers' => [$providerBinding]]);
    resetPulseSingletons();

    // Next provider run must respect cooldown on the expired event and NOT re-record it as unread.
    $afterDismiss = loadPulseNotices($user);

    expect($afterDismiss)->toHaveCount(3)
        ->and(array_column($afterDismiss, 'id'))->not->toContain("p:burst_activity:{$expiredSource->id}")
        ->and($events[4]->fresh()->status)->toBe('expired');
});
