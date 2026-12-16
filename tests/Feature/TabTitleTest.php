<?php

declare(strict_types=1);

use App\Models\Source;
use App\Models\User;
use App\Models\UserSourceSetting;

beforeEach(function () {
    config(['app.name' => 'Neuplace']);
    $this->user = User::factory()->create();
    $this->actingAs($this->user);
});

it('renders Neuplace as the tab title on the Updates page', function () {
    $this->get(route('updates.index'))
        ->assertOk()
        ->assertSee('<title>Neuplace</title>', escape: false);
});

it('renders Neuplace as the tab title on a source page', function () {
    $source = Source::factory()->create(['source_name' => 'Example Dispatch']);

    UserSourceSetting::create([
        'user_id' => $this->user->id,
        'source_id' => $source->id,
        'status' => 'active',
    ]);

    $this->get(route('sources.show', $source))
        ->assertOk()
        ->assertSee('<title>Neuplace</title>', escape: false);
});

it('renders Neuplace as the tab title on the Settings page', function () {
    $this->get(route('settings.index'))
        ->assertOk()
        ->assertSee('<title>Neuplace</title>', escape: false);
});
