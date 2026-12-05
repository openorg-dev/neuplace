<?php

use App\Models\User;
use Livewire\Volt\Volt;

it('shows Managed by Google instead of the update link for Google users', function () {
    $user = User::factory()->create(['google_id' => 'g-123']);

    Volt::actingAs($user)->test('settings.profile')
        ->assertSee('Managed by Google')
        ->assertDontSee('Update Email Address');
});
