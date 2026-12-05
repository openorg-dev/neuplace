<?php

use App\Events\GmailInitialProcessUpdated;
use App\Jobs\FinalizeOnboardingJob;
use App\Models\ExtractedEmail;
use App\Models\Integration;
use App\Models\User;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;

beforeEach(function () {
    $this->user = User::factory()->create();

    // Create an active integration that should be finalized
    $this->integration = Integration::forceCreate([
        'user_id' => $this->user->id,
        'provider' => 'gmail',
        'phase' => Integration::PHASE_FINALIZING,
    ]);
});

it('forces integration to done if max reschedules (20) reached', function () {
    Log::shouldReceive('error')->once()->withArgs(function ($message) {
        return str_contains($message, 'Max reschedules reached');
    });

    Log::shouldReceive('warning')->byDefault(); // ignore valid transition logs

    $job = new FinalizeOnboardingJob($this->user->id, 20); // Attempt 20
    $job->handle();

    expect($this->integration->fresh()->phase)->toBe(Integration::PHASE_DONE);
});

it('reschedules itself if there are still pending emails', function () {
    Queue::fake();
    Event::fake([GmailInitialProcessUpdated::class]);

    // Create a pending email
    ExtractedEmail::factory()->create([
        'user_id' => $this->user->id,
        'status' => 'pending',
    ]);

    $job = new FinalizeOnboardingJob($this->user->id, 2);
    $job->handle();

    // Assert a new job was dispatched with attempt + 1
    Queue::assertPushed(FinalizeOnboardingJob::class, function ($job) {
        return $job->userId === $this->user->id && $job->attempt === 3;
    });

    // Assert event was broadcasted for finalizing
    Event::assertDispatched(GmailInitialProcessUpdated::class, function ($event) {
        return $event->status === 'finalizing';
    });
});

it('finalizes integration and broadcasts done if no pending emails', function () {
    Event::fake([GmailInitialProcessUpdated::class]);

    // Set a known state in cache to avoid conflicts across tests, though pest is isolated
    Cache::forget("finalize_broadcasted_user_{$this->user->id}");

    $job = new FinalizeOnboardingJob($this->user->id, 1);
    $job->handle();

    expect($this->integration->fresh()->phase)->toBe(Integration::PHASE_DONE)
        ->and(Cache::has("finalize_broadcasted_user_{$this->user->id}"))->toBeTrue();

    // First event is 'finalizing', second is 'done'
    Event::assertDispatched(GmailInitialProcessUpdated::class, function ($event) {
        return $event->status === 'done';
    });
});

it('exits silently if lock cannot be acquired', function () {
    // Force the lock to throw a LockTimeoutException
    Cache::shouldReceive('lock')->andReturnSelf();
    Cache::shouldReceive('block')->andThrow(new LockTimeoutException);

    Log::shouldReceive('info')->once()->withArgs(function ($message) {
        return str_contains($message, 'another instance running');
    });

    $job = new FinalizeOnboardingJob($this->user->id, 1);

    // Should not throw an exception, should handle it silently
    $job->handle();

    // Integration should still be finalizing
    expect($this->integration->fresh()->phase)->toBe(Integration::PHASE_FINALIZING);
});

it('transitions integration to failed and broadcasts when failed() hook is called', function () {
    Event::fake([GmailInitialProcessUpdated::class]);

    Log::shouldReceive('error')->once();

    $job = new FinalizeOnboardingJob($this->user->id, 1);
    $job->failed(new \Exception('Some random job failure'));

    expect($this->integration->fresh()->phase)->toBe(Integration::PHASE_FAILED);

    Event::assertDispatched(GmailInitialProcessUpdated::class, function ($event) {
        return $event->status === 'failed';
    });
});

it('ignores youtube rss records and finalizes without infinite loop', function () {
    Event::fake([\App\Events\GmailInitialProcessUpdated::class]);
    Cache::forget("finalize_broadcasted_user_{$this->user->id}");

    // No pending Gmail emails, but a pending RSS record from YouTube
    \App\Models\ExtractedEmail::factory()->create([
        'user_id' => $this->user->id,
        'source_type' => 'rss',        // YouTube origin
        'status' => 'pending',
    ]);

    $job = new \App\Jobs\FinalizeOnboardingJob($this->user->id, 1);
    $job->handle();

    expect($this->integration->fresh()->phase)->toBe(Integration::PHASE_DONE);
});

it('counts only email sources in completion notification, not youtube rss sources', function () {
    Event::fake([\App\Events\GmailInitialProcessUpdated::class]);
    Cache::forget("finalize_broadcasted_user_{$this->user->id}");

    // Email source + setting
    $emailSource = \App\Models\Source::factory()->create(['source_type' => 'email']);
    \App\Models\UserSourceSetting::factory()->create([
        'user_id' => $this->user->id,
        'source_id' => $emailSource->id,
    ]);

    // RSS (YouTube) source + setting — must NOT be counted
    $rssSource = \App\Models\Source::factory()->create(['source_type' => 'rss']);
    \App\Models\UserSourceSetting::factory()->create([
        'user_id' => $this->user->id,
        'source_id' => $rssSource->id,
    ]);

    \App\Models\ExtractedEmail::factory()->create([
        'user_id' => $this->user->id,
        'source_type' => 'email',
        'status' => 'done',
    ]);

    $notificationSpy = Mockery::spy(\App\Services\NotificationService::class);
    app()->instance(\App\Services\NotificationService::class, $notificationSpy);

    $job = new \App\Jobs\FinalizeOnboardingJob($this->user->id, 1);
    $job->handle();

    $notificationSpy->shouldHaveReceived('notify')
        ->withArgs(function (...$args) {
            $meta = collect($args)->firstWhere(fn ($v) => is_array($v) && isset($v['description']));

            return $meta && str_contains($meta['description'], '1 emails across 1 sources');
        });
});

it('only checks email source_type when determining pending status', function () {
    Queue::fake();
    Event::fake([\App\Events\GmailInitialProcessUpdated::class]);

    // Only a pending RSS record exists, no email records
    \App\Models\ExtractedEmail::factory()->create([
        'user_id' => $this->user->id,
        'source_type' => 'rss',
        'status' => 'processing',
    ]);

    $job = new \App\Jobs\FinalizeOnboardingJob($this->user->id, 1);
    $job->handle();

    Queue::assertNotPushed(\App\Jobs\FinalizeOnboardingJob::class);
});
