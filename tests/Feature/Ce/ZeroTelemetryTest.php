<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;

uses(RefreshDatabase::class);

it('makes zero outbound HTTP calls or telemetry dispatches in CE build', function () {
    Http::preventStrayRequests();
    Queue::fake();

    $user = User::factory()->create(['email_verified_at' => now()]);
    allowCeUser($user);

    report(new RuntimeException('CE zero telemetry probe'));

    $this->get('/login')->assertOk();
    $this->actingAs($user);
    $this->get('/updates')->assertOk();
    $this->get('/settings/profile')->assertOk();
    $this->get('/settings/viewer')->assertOk();

    Http::assertNothingSent();
    Queue::assertNothingPushed();
});
