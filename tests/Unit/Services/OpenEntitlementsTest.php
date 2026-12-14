<?php

use App\Models\User;
use App\Services\EntitlementService;

it('implements open CE defaults in core EntitlementService', function () {
    $service = new EntitlementService;
    $user = new User;

    expect($service->canSync($user))->toBeTrue()
        ->and($service->canAccessFeature($user, 'any'))->toBeTrue()
        ->and($service->canUseAutoReadUpdates($user))->toBeTrue()
        ->and($service->canUseMediaScreen($user))->toBeFalse()
        ->and($service->retentionLimit($user, 90))->toBe(90)
        ->and($service->retentionLimit($user, null, 7))->toBe(7);
});
