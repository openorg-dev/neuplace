<?php

use App\Livewire\UserUpdates;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

uses(RefreshDatabase::class);

it('reloads spotlight from the cache when subjects were cleaned in the background', function () {
    $this->actingAs(User::factory()->create());

    $stale = ['id' => 999, 'type' => 'update', 'subject' => '🌦️ Stale title'];

    Livewire::test(UserUpdates::class)
        ->set('spotlight', [$stale])
        ->set('spotlightLoaded', true)
        ->dispatch('business.subjects.cleaned')
        ->assertSet('spotlightLoaded', true)
        ->assertNotSet('spotlight', [$stale]);
});
