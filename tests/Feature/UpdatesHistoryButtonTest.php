<?php

declare(strict_types=1);

use App\Livewire\UserUpdates;
use App\Models\User;
use Livewire\Livewire;

it('shows a History button in the Updates header targeting the recently-read viewer', function () {
    $user = User::factory()->create();

    $component = Livewire::actingAs($user)
        ->test(UserUpdates::class)
        ->call('loadFeeds');

    $component->assertSeeHtml('aria-label="History"');

    $normalizedHtml = str_replace('\/', '/', $component->html());

    expect($normalizedHtml)->toContain(route('recently-read.viewer'));
});
