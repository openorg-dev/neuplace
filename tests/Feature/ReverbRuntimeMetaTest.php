<?php

declare(strict_types=1);

use App\Models\User;

it('renders the public reverb-key meta tag without leaking the reverb app secret', function () {
    config()->set('reverb.apps.apps.0.key', 'test-public-reverb-key');
    config()->set('reverb.apps.apps.0.secret', 'super-secret-reverb-value-do-not-leak');

    $user = User::factory()->create();

    $response = $this->actingAs($user)->get(route('updates.index'));

    $response->assertOk();
    $response->assertSee('<meta name="reverb-key" content="test-public-reverb-key">', false);
    $response->assertDontSee('super-secret-reverb-value-do-not-leak');
});
