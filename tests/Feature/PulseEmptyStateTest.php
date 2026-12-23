<?php

declare(strict_types=1);

use App\Cache\PulseInsightsCache;
use App\Livewire\Pulse\PulseFeed;
use App\Livewire\UserUpdates;
use App\Models\Integration;
use App\Models\PulseEvent;
use App\Models\Source;
use App\Models\User;
use App\Recon\Modules\PulseModule;
use App\Recon\ReconEngine;
use App\Services\NotificationService;
use App\Services\Pulse\Contracts\InsightProvider;
use App\Services\Pulse\DTO\Insight;
use App\Services\Pulse\DTO\PulseDataset;
use App\Services\Pulse\Enums\RationaleType;
use App\Services\Pulse\PulseEngine;
use Illuminate\Support\Facades\Cache;
use Livewire\Livewire;

function fakePulseNotice(string $id, string $message, string $rationale = 'Unusual activity this week.', string $pulseKey = 'volume_spike'): array
{
    return [
        'id' => $id,
        'type' => 'pulse.insight',
        'message' => $message,
        'is_read' => false,
        'is_dismissible' => true,
        'display_mode' => 'notice',
        'meta' => [
            'description' => $rationale,
            'pulse_key' => $pulseKey,
            'source_id' => 1,
        ],
        'ui_config' => [
            'style' => 'intelligence',
            'icon' => 'lightning',
        ],
        'ui_actions' => [],
    ];
}

it('walks the PulseFeed empty-state journey from cards to dismiss all to a new insight arriving behind the banner', function () {
    Cache::flush();
    config(['pulse.debug' => false, 'pulse.providers' => []]);

    $user = User::factory()->create(['created_at' => now()->subDays(30)]);
    $sources = Source::factory()->count(3)->create();

    $messages = [
        'Source Alpha sent more updates than usual.',
        'Source Beta sent more updates than usual.',
    ];

    foreach ([0, 1] as $index) {
        PulseEvent::create([
            'user_id' => $user->id,
            'insight_key' => 'spike',
            'source_id' => $sources[$index]->id,
            'status' => 'unread',
            'shown_at' => now()->subMinutes(10 + $index),
            'payload' => array_replace_recursive(
                fakePulseNotice("p:spike:{$sources[$index]->id}", $messages[$index], pulseKey: 'spike'),
                ['meta' => ['source_id' => $sources[$index]->id]]
            ),
        ]);
    }

    $component = Livewire::actingAs($user)
        ->test(PulseFeed::class)
        ->assertSee($messages[0])
        ->assertSee($messages[1])
        ->assertDontSee('All caught up');

    $component->call('handlePulseAction', "p:spike:{$sources[0]->id}", -1)
        ->assertDontSee($messages[0])
        ->assertSee($messages[1])
        ->assertDontSee('All caught up');

    $component->call('handlePulseAction', "p:spike:{$sources[1]->id}", -1)
        ->assertDontSee($messages[0])
        ->assertDontSee($messages[1])
        ->assertSee('All caught up');

    // A new insight arrives with the next sync: it waits behind the banner, the list does not move.
    $newSource = $sources[2];
    $provider = new class($newSource) implements InsightProvider
    {
        public function __construct(private Source $source) {}

        public function evaluate(User $user, PulseDataset $dataset): ?Insight
        {
            return new Insight(
                key: 'spike',
                score: 80,
                title: 'Spike',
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
    app()->instance('test.pulse.empty_state_provider', $provider);
    config(['pulse.providers' => ['test.pulse.empty_state_provider']]);
    app()->forgetInstance(PulseEngine::class);
    app()->forgetInstance(PulseModule::class);
    app()->forgetInstance(ReconEngine::class);
    PulseInsightsCache::invalidate($user->id);

    // The banner stays quiet for a while after the list was built.
    $this->travel(31)->minutes();

    $component->call('refreshPulse')
        ->assertCount('pulseInsights', 0)
        ->assertSee('All caught up')
        ->assertSee('New items available');

    $component->call('applyNewItems')
        ->assertCount('pulseInsights', 1)
        ->assertDontSee('All caught up')
        ->assertDontSee('New items available');
});

it('keeps the Pulse section header rendered without pulseCount x-show when Pulse is enabled', function () {
    $user = User::factory()->create();

    $this->mock(NotificationService::class, function ($mock) {
        $mock->shouldReceive('getPulseCandidates')->andReturn([]);
        $mock->shouldReceive('commitPulseList');
    });

    Livewire::actingAs($user)
        ->test(UserUpdates::class)
        ->call('loadFeeds')
        ->assertSeeLivewire('pulse.pulse-feed')
        ->assertSee('Pulse')
        ->assertDontSeeHtml('x-show="pulseCount > 0"');
});

it('does not render the Pulse section when showsPulse is disabled', function () {
    $user = User::factory()->create();
    $user->setPreference('home_feed', ['pulse' => false, 'spotlight' => true]);

    Livewire::actingAs($user)
        ->test(UserUpdates::class)
        ->call('loadFeeds')
        ->assertDontSeeLivewire('pulse.pulse-feed')
        ->assertDontSee('Pulse');
});

it('does not render the Pulse section during the learning period', function () {
    $user = User::factory()->create();
    $integration = Integration::forceCreate([
        'user_id' => $user->id,
        'provider' => 'gmail',
        'phase' => Integration::PHASE_DONE,
    ]);
    $integration->forceFill(['created_at' => now()->subHours(6)])->save();

    expect($user->isLearningSources())->toBeTrue();

    Livewire::actingAs($user)
        ->test(UserUpdates::class)
        ->call('loadFeeds')
        ->assertDontSeeLivewire('pulse.pulse-feed')
        ->assertDontSee('Pulse');
});
