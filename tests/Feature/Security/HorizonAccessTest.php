<?php

use App\Models\User;
use Illuminate\Support\Facades\Gate;

it('protects horizon dashboard from guests', function () {
    $response = $this->get('/horizon');

    // Either redirected to login or forbidden
    expect($response->status())->toBeIn([302, 403, 401]);
});

it('allows viewHorizon gate in CE only for the first CE_ALLOWED_EMAILS address', function () {
    $owner = User::factory()->create(['email' => 'owner@example.com']);
    $member = User::factory()->create(['email' => 'member@example.com']);

    allowCeUser($owner, $member);

    expect(Gate::forUser($owner)->allows('viewHorizon'))->toBeTrue()
        ->and(Gate::forUser($member)->allows('viewHorizon'))->toBeFalse();
});
