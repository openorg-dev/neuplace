<?php

use App\Jobs\SyncRssSourcesDispatchJob;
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

    // Opening /updates may queue the user's own RSS refresh (sync on start). That is a feature job
    // for the user's sources, not telemetry; nothing else may be queued.
    expect(array_keys(Queue::pushedJobs()))->each->toBe(SyncRssSourcesDispatchJob::class);
});
