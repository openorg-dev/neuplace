<?php

declare(strict_types=1);

use App\Livewire\Pulse\PulseFeed;
use App\Livewire\UserUpdates;
use App\Models\Integration;
use App\Models\User;
use App\Services\NotificationService;
use App\Services\Pulse\PulseActionService;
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

it('walks the PulseFeed empty-state journey from cards to dismiss all to a new insight arriving', function () {
    $user = User::factory()->create();

    $initialNotices = [
        fakePulseNotice('p:spike:1', 'Source Alpha sent more updates than usual.'),
        fakePulseNotice('p:spike:2', 'Source Beta sent more updates than usual.'),
    ];

    $nextNotices = [
        fakePulseNotice('p:spike:3', 'Source Gamma just surged today.'),
    ];

    $notificationMock = $this->mock(NotificationService::class);
    $notificationMock->shouldReceive('getDynamicPulseInsightsViaRecon')
        ->with($user->id)
        ->once()
        ->andReturn($initialNotices);
    $notificationMock->shouldReceive('getDynamicPulseInsightsViaRecon')
        ->with($user->id)
        ->once()
        ->andReturn($nextNotices);

    $this->mock(PulseActionService::class, function ($mock) {
        $mock->shouldReceive('handle')->andReturn(true);
    });

    $component = Livewire::actingAs($user)
        ->test(PulseFeed::class)
        ->assertSee('Source Alpha sent more updates than usual.')
        ->assertSee('Source Beta sent more updates than usual.')
        ->assertDontSee('Nothing new right now.');

    $component->call('handlePulseAction', 'p:spike:1', -1)
        ->assertDontSee('Source Alpha sent more updates than usual.')
        ->assertSee('Source Beta sent more updates than usual.')
        ->assertDontSee('Nothing new right now.');

    $component->call('handlePulseAction', 'p:spike:2', -1)
        ->assertDontSee('Source Alpha sent more updates than usual.')
        ->assertDontSee('Source Beta sent more updates than usual.')
        ->assertSee('Nothing new right now.');

    $component->call('refreshPulse')
        ->assertSee('Source Gamma just surged today.')
        ->assertDontSee('Nothing new right now.');
});

it('keeps the Pulse section header rendered without pulseCount x-show when Pulse is enabled', function () {
    $user = User::factory()->create();

    $this->mock(NotificationService::class, function ($mock) {
        $mock->shouldReceive('getDynamicPulseInsightsViaRecon')->andReturn([]);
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
