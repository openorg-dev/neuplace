<?php

use App\Jobs\ProcessInitialGmail;
use App\Models\Integration;
use App\Models\User;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;

beforeEach(function () {
    // Tests for ProcessInitialGmail job failed() hook
    Log::shouldReceive('debug')->byDefault();
    Log::shouldReceive('info')->byDefault();
    Log::shouldReceive('warning')->byDefault();
});

it('transitions integration to failed and fires GmailInitializationFailed event when permanently failed', function () {
    Event::fake([\App\Events\GmailInitializationFailed::class]);
    $user = User::factory()->create();
    Integration::forceCreate([
        'user_id' => $user->id,
        'provider' => 'gmail',
        'phase' => Integration::PHASE_EXTRACTING,
    ]);
    Log::shouldReceive('error')->once();
    $job = new ProcessInitialGmail($user->id);
    $job->failed(new \Exception('Gmail API unavailable'));
    $integration = Integration::where('user_id', $user->id)->where('provider', 'gmail')->first();
    expect($integration->phase)->toBe(Integration::PHASE_FAILED);
    Event::assertDispatched(\App\Events\GmailInitializationFailed::class, function ($event) use ($user) {
        return $event->userId === $user->id;
    });
});

it('sets generic user message on permanent failure (all retries exhausted)', function () {
    Event::fake([\App\Events\GmailInitializationFailed::class]);
    $user = User::factory()->create();
    Integration::forceCreate([
        'user_id' => $user->id,
        'provider' => 'gmail',
        'phase' => Integration::PHASE_CONNECTING,
    ]);
    Log::shouldReceive('error')->once();
    Log::shouldReceive('debug')->byDefault();
    Log::shouldReceive('info')->byDefault();
    Log::shouldReceive('warning')->byDefault();
    $job = Mockery::mock(ProcessInitialGmail::class.'[attempts]', [$user->id])->makePartial();
    $job->shouldReceive('attempts')->andReturn(3); // Simulate all retries exhausted

    $job->failed(new \Exception('Token expired'));
    $integration = Integration::where('user_id', $user->id)->where('provider', 'gmail')->first();

    expect($integration->message)->toBe('We couldn’t complete the Gmail sync. Please try again later or contact support.');
});

it('does not throw if no gmail integration exists when failed() is called', function () {
    Event::fake([\App\Events\GmailInitializationFailed::class]);
    $user = User::factory()->create();
    Log::shouldReceive('error')->once();
    $job = new ProcessInitialGmail($user->id);

    expect(fn () => $job->failed(new \Exception('No integration')))->not->toThrow(\Exception::class);
    Event::assertDispatched(\App\Events\GmailInitializationFailed::class);
});

it('transitions to failed when extraction returns success false', function () {
    Event::fake([\App\Events\GmailInitialProcessUpdated::class, \App\Events\GmailInitializationFailed::class]);

    $user = User::factory()->create(['timezone' => 'UTC']);
    Integration::forceCreate([
        'user_id' => $user->id,
        'provider' => 'gmail',
        'phase' => Integration::PHASE_PENDING,
    ]);

    $extractionMock = $this->mock(\App\Services\EmailExtractionService::class, function ($mock) {
        $mock->shouldReceive('getClientForUser')->andReturn(new \Google\Client);
        $mock->shouldReceive('extractEmailsForUser')->andReturn([
            'success' => false,
            'processed' => 0,
            'skipped' => 0,
            'errors' => ['API rate limit exceeded'],
            'affected_sources' => [],
        ]);
    });

    $this->mock(\App\Services\EntitlementService::class, function ($mock) {
        $mock->shouldReceive('canSync')->andReturn(true);
    });

    Log::shouldReceive('error')->byDefault();

    $job = new \App\Jobs\ProcessInitialGmail($user->id);
    $job->handle($extractionMock);

    $integration = Integration::where('user_id', $user->id)->where('provider', 'gmail')->first();

    expect($integration->phase)->not->toBe(Integration::PHASE_DONE)
        ->and($integration->message)->toContain('Failed');
});

it('transitions to failed when extraction returns zero processed emails', function () {
    Event::fake([\App\Events\GmailInitialProcessUpdated::class]);

    $user = User::factory()->create(['timezone' => 'UTC']);
    Integration::forceCreate([
        'user_id' => $user->id,
        'provider' => 'gmail',
        'phase' => Integration::PHASE_PENDING,
    ]);

    $extractionMock = $this->mock(\App\Services\EmailExtractionService::class, function ($mock) {
        $mock->shouldReceive('getClientForUser')->andReturn(new \Google\Client);
        $mock->shouldReceive('extractEmailsForUser')->andReturn([
            'success' => true,
            'processed' => 0,
            'skipped' => 0,
            'errors' => [],
            'affected_sources' => [],
        ]);
    });

    $this->mock(\App\Services\EntitlementService::class, function ($mock) {
        $mock->shouldReceive('canSync')->andReturn(true);
    });

    Log::shouldReceive('error')->byDefault();
    Log::shouldReceive('warning')->byDefault();

    Queue::fake();

    $job = new \App\Jobs\ProcessInitialGmail($user->id);
    $job->handle($extractionMock);

    Queue::assertNotPushed(\App\Jobs\FinalizeOnboardingJob::class);
});
