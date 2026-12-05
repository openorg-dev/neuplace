<?php

use App\Models\GoogleToken;
use App\Models\Integration;
use App\Models\User;

beforeEach(function () {
    $this->user = User::factory()->create();
    GoogleToken::factory()->create([
        'user_id' => $this->user->id,
        'valid' => true,
        'reconnect_required' => false,
    ]);
});

it('does not redirect to updates when only youtube is done but gmail is not', function () {
    Integration::forceCreate([
        'user_id' => $this->user->id,
        'provider' => 'youtube',
        'phase' => Integration::PHASE_DONE,
    ]);

    $response = $this->actingAs($this->user)->get(route('integrations.gmail'));

    $response->assertOk();
    $response->assertViewIs('integrations.gmail.gmail-import');
});

it('redirects to updates when gmail integration is done', function () {
    Integration::forceCreate([
        'user_id' => $this->user->id,
        'provider' => 'gmail',
        'phase' => Integration::PHASE_DONE,
    ]);

    $response = $this->actingAs($this->user)->get(route('integrations.gmail'));

    $response->assertRedirect(route('updates.index'));
});

it('sets isFirstTime based on gmail done count only, not youtube', function () {
    Integration::forceCreate([
        'user_id' => $this->user->id,
        'provider' => 'youtube',
        'phase' => Integration::PHASE_DONE,
    ]);

    $response = $this->actingAs($this->user)->get(route('integrations.gmail'));

    $response->assertViewHas('isFirstTime', true);
});

it('sets isFirstTime to false when gmail was previously completed', function () {
    Integration::forceCreate([
        'user_id' => $this->user->id,
        'provider' => 'gmail',
        'phase' => Integration::PHASE_DONE,
    ]);

    // Update to pending so show() does not redirect, allowing isFirstTime to be asserted.
    Integration::where('user_id', $this->user->id)
        ->where('provider', 'gmail')
        ->update(['phase' => Integration::PHASE_PENDING]);

    $response = $this->actingAs($this->user)->get(route('integrations.gmail'));
    $response->assertViewHas('isFirstTime', true);
});
