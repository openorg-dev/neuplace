<?php

use App\Exceptions\InvalidIntegrationTransitionException;
use App\Models\Integration;
use App\Models\User;
use Illuminate\Support\Facades\Log;

beforeEach(function () {
    $this->user = User::factory()->create();
});

it('allows valid transition from pending to connecting', function () {
    $integration = Integration::forceCreate([
        'user_id' => $this->user->id,
        'provider' => 'gmail',
        'phase' => Integration::PHASE_PENDING,
    ]);

    $integration->transitionTo(Integration::PHASE_CONNECTING, 'Starting connection');

    expect($integration->fresh()->phase)->toBe(Integration::PHASE_CONNECTING)
        ->and($integration->fresh()->message)->toBe('Starting connection');
});

it('allows valid transition from connecting to extracting', function () {
    $integration = Integration::forceCreate([
        'user_id' => $this->user->id,
        'provider' => 'gmail',
        'phase' => Integration::PHASE_CONNECTING,
    ]);

    $integration->transitionTo(Integration::PHASE_EXTRACTING);
    expect($integration->fresh()->phase)->toBe(Integration::PHASE_EXTRACTING);
});

it('throws InvalidIntegrationTransitionException for invalid transition from done to extracting', function () {
    $integration = Integration::forceCreate([
        'user_id' => $this->user->id,
        'provider' => 'gmail',
        'phase' => Integration::PHASE_DONE,
    ]);

    Log::shouldReceive('error')->once();

    $integration->transitionTo(Integration::PHASE_EXTRACTING);
})->throws(InvalidIntegrationTransitionException::class);

it('allows transition from revoked to pending for reconnection', function () {
    $integration = Integration::forceCreate([
        'user_id' => $this->user->id,
        'provider' => 'gmail',
        'phase' => Integration::PHASE_REVOKED,
    ]);

    $integration->transitionTo(Integration::PHASE_PENDING, 'Reconnecting...');

    expect($integration->fresh()->phase)->toBe(Integration::PHASE_PENDING)
        ->and($integration->fresh()->message)->toBe('Reconnecting...');
});

it('still blocks invalid transitions from revoked like revoked to done', function () {
    $integration = Integration::forceCreate([
        'user_id' => $this->user->id,
        'provider' => 'gmail',
        'phase' => Integration::PHASE_REVOKED,
    ]);

    Log::shouldReceive('error')->once();

    $integration->transitionTo(Integration::PHASE_DONE);
})->throws(InvalidIntegrationTransitionException::class);

it('throws InvalidIntegrationTransitionException for skipping phases like failed to done', function () {
    $integration = Integration::forceCreate([
        'user_id' => $this->user->id,
        'provider' => 'gmail',
        'phase' => Integration::PHASE_FAILED,
    ]);

    Log::shouldReceive('error')->once();

    $integration->transitionTo(Integration::PHASE_DONE);
})->throws(InvalidIntegrationTransitionException::class);

it('bypasses validation with initializePhase', function () {
    $integration = new Integration([
        'user_id' => $this->user->id,
        'provider' => 'gmail',
    ]);

    // Default model state is null/empty for phase, but initializePhase writes directly
    $integration->initializePhase(Integration::PHASE_PENDING, 'Initial setup');

    expect($integration->fresh()->phase)->toBe(Integration::PHASE_PENDING)
        ->and($integration->fresh()->message)->toBe('Initial setup');
});

it('revokes all active integrations for a user via revokeAllForUser', function () {
    Integration::forceCreate(['user_id' => $this->user->id, 'provider' => 'gmail', 'phase' => Integration::PHASE_PENDING]);
    Integration::forceCreate(['user_id' => $this->user->id, 'provider' => 'youtube', 'phase' => Integration::PHASE_DONE]);

    // Already revoked shouldn't be touched (though practically it's the same state)
    Integration::forceCreate(['user_id' => $this->user->id, 'provider' => 'twitter', 'phase' => Integration::PHASE_REVOKED]);

    Integration::revokeAllForUser($this->user->id);

    $integrations = Integration::where('user_id', $this->user->id)->get();

    foreach ($integrations as $integration) {
        expect($integration->phase)->toBe(Integration::PHASE_REVOKED);
    }
});

it('does not affect other users when calling revokeAllForUser', function () {
    $otherUser = User::factory()->create();

    Integration::forceCreate(['user_id' => $this->user->id, 'provider' => 'gmail', 'phase' => Integration::PHASE_PENDING]);
    Integration::forceCreate(['user_id' => $otherUser->id, 'provider' => 'youtube', 'phase' => Integration::PHASE_DONE]);

    Integration::revokeAllForUser($this->user->id);

    expect(Integration::where('user_id', $this->user->id)->first()->phase)->toBe(Integration::PHASE_REVOKED)
        ->and(Integration::where('user_id', $otherUser->id)->first()->phase)->toBe(Integration::PHASE_DONE);
});
