<?php

use App\Models\Integration;
use App\Models\User;
use App\Models\UserNotification;

it('denies access to integration if user is not owner', function () {
    $owner = User::factory()->create();
    $other = User::factory()->create();
    $integration = Integration::forceCreate([
        'user_id' => $owner->id,
        'provider' => 'gmail',
        'phase' => Integration::PHASE_DONE,
    ]);

    expect($owner->can('view', $integration))->toBeTrue();
    expect($other->can('view', $integration))->toBeFalse();

    expect($owner->can('update', $integration))->toBeTrue();
    expect($other->can('update', $integration))->toBeFalse();

    expect($owner->can('delete', $integration))->toBeTrue();
    expect($other->can('delete', $integration))->toBeFalse();
});

it('denies access to user notification if user is not owner', function () {
    $owner = User::factory()->create();
    $other = User::factory()->create();
    $notification = UserNotification::forceCreate([
        'user_id' => $owner->id,
        'type' => 'test',
        'message' => 'test',
    ]);

    expect($owner->can('view', $notification))->toBeTrue();
    expect($other->can('view', $notification))->toBeFalse();

    expect($owner->can('update', $notification))->toBeTrue();
    expect($other->can('update', $notification))->toBeFalse();

    expect($owner->can('delete', $notification))->toBeTrue();
    expect($other->can('delete', $notification))->toBeFalse();
});
