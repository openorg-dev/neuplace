<?php

declare(strict_types=1);

use App\Livewire\UserUpdates;
use App\Models\Integration;
use App\Models\User;
use App\Services\NotificationService;
use Livewire\Livewire;

function userWithGmailConnectedAt(\DateTimeInterface $connectedAt): User
{
    $user = User::factory()->create();
    $integration = Integration::forceCreate([
        'user_id' => $user->id,
        'provider' => 'gmail',
        'phase' => Integration::PHASE_DONE,
    ]);
    $integration->forceFill(['created_at' => $connectedAt])->save();

    return $user;
}

/*
 * Spotlight and Pulse stay silent during the initial learning period after Gmail is connected.
 */
it('keeps Spotlight and Pulse quiet for the first days after Gmail is connected', function () {
    $user = userWithGmailConnectedAt(now()->subHours(6));

    expect($user->isLearningSources())->toBeTrue()
        ->and(app(NotificationService::class)->getDynamicPulseInsightsViaRecon($user->id))->toBe([]);

    Livewire::actingAs($user)->test(UserUpdates::class)
        ->call('loadFeeds')
        ->assertSet('spotlight', [])
        ->assertSee('Spotlight starts')
        ->assertSee('hide for now');
});

it('hides the learning block and header when hide_empty_spotlight is set', function () {
    $user = userWithGmailConnectedAt(now()->subHours(6));

    Livewire::actingAs($user)->test(UserUpdates::class)
        ->call('loadFeeds')
        ->assertSee('Spotlight starts')
        ->call('hideEmptySpotlight')
        ->assertDontSee('Spotlight starts')
        ->assertDontSeeHtml('wire:click="hideEmptySpotlight"');

    expect($user->fresh()->preferences['dashboard']['hide_empty_spotlight'] ?? false)->toBeTrue();
});

it('does not render the learning block when hide_empty_spotlight is already set', function () {
    $user = userWithGmailConnectedAt(now()->subHours(6));
    $user->update(['preferences' => ['dashboard' => ['hide_empty_spotlight' => true]]]);

    Livewire::actingAs($user)->test(UserUpdates::class)
        ->call('loadFeeds')
        ->assertDontSee('Spotlight starts')
        ->assertDontSee('Pulse')
        ->assertDontSeeText('Spotlight');
});

it('lets Spotlight speak once the learning period is over', function () {
    $user = userWithGmailConnectedAt(now()->subDays(config('spotlight.learning_days') + 1));

    expect($user->isLearningSources())->toBeFalse();

    Livewire::actingAs($user)->test(UserUpdates::class)
        ->call('loadFeeds')
        ->assertDontSee('Spotlight starts');
});

it('has no learning period for a user who never connected Gmail', function () {
    expect(User::factory()->create()->isLearningSources())->toBeFalse();
});
