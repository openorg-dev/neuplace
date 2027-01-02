<?php

declare(strict_types=1);

use App\Enums\SourceType;
use App\Events\SyncGmailCompleted;
use App\Exceptions\GoogleReconnectRequiredException;
use App\Jobs\ProcessSyncGmail;
use App\Jobs\SyncRssFeedsJob;
use App\Jobs\SyncRssSourcesDispatchJob;
use App\Livewire\NotificationCenter;
use App\Models\GoogleToken;
use App\Models\Integration;
use App\Models\Source;
use App\Models\User;
use App\Models\UserNotification;
use App\Models\UserSourceSetting;
use App\Services\CircuitBreakerService;
use App\Services\EmailExtractionService;
use App\Services\NotificationService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;

beforeEach(function () {
    Cache::flush();
});

function createGmailUser(
    ?Carbon $lastSyncedAt = null,
    string $phase = Integration::PHASE_DONE,
    bool $tokenValid = true,
    bool $reconnectRequired = false,
): User {
    $user = User::factory()->create([
        'last_synced_at' => $lastSyncedAt,
    ]);

    Integration::create([
        'user_id' => $user->id,
        'provider' => 'gmail',
        'phase' => $phase,
    ]);

    GoogleToken::factory()->create([
        'user_id' => $user->id,
        'valid' => $tokenValid,
        'reconnect_required' => $reconnectRequired,
    ]);

    return $user;
}

function mockEmailExtractionResult(array $result): EmailExtractionService
{
    $mock = Mockery::mock(EmailExtractionService::class);
    $mock->shouldReceive('extractEmailsForUser')->andReturn($result);

    return $mock;
}

it('dispatches Gmail sync once on first authenticated page load for a stale user, shows the syncing notice, and clears it silently on completion', function () {
    Queue::fake();
    Event::fake([SyncGmailCompleted::class]);

    $user = createGmailUser(lastSyncedAt: now()->subDays(3));

    $this->actingAs($user)
        ->get(route('updates.index'))
        ->assertOk()
        ->assertSee('Syncing your updates...');

    Queue::assertPushed(ProcessSyncGmail::class, 1);
    Queue::assertPushed(ProcessSyncGmail::class, function (ProcessSyncGmail $job) use ($user): bool {
        return $job->userId === $user->id
            && $job->queue === config('integrations.gmail.sync.queue', 'gmail-sync');
    });

    expect(Cache::has("sync_on_start:active:{$user->id}"))->toBeTrue();

    $component = Livewire::actingAs($user)->test(NotificationCenter::class);
    $syncNotice = collect($component->get('notices'))
        ->first(fn (array $notice): bool => str_contains((string) ($notice['message'] ?? ''), 'Syncing your updates...'));

    expect($syncNotice)->not->toBeNull()
        ->and($syncNotice['display_mode'] ?? null)->toBe('notice')
        ->and($syncNotice['is_dismissible'] ?? null)->toBeFalse();

    $extractionService = mockEmailExtractionResult([
        'success' => true,
        'processed' => 0,
        'skipped' => 0,
        'errors' => [],
        'affected_sources' => [],
    ]);

    (new ProcessSyncGmail($user->id))->handle($extractionService);

    expect(Cache::has("sync_on_start:active:{$user->id}"))->toBeFalse();

    Event::assertDispatched(SyncGmailCompleted::class, function (SyncGmailCompleted $event) use ($user): bool {
        return $event->userId === $user->id;
    });

    $component
        ->dispatch('updates.sync.completed', userId: $user->id, stats: ['new_updates' => 0], affectedSourceIds: [])
        ->assertDontSee('Syncing your updates...')
        ->assertDontSee("You're all caught up")
        ->assertNotDispatched('toast');

    $remainingSyncNotice = collect($component->get('notices'))
        ->first(fn (array $notice): bool => str_contains((string) ($notice['message'] ?? ''), 'Syncing your updates...'));

    expect($remainingSyncNotice)->toBeNull();
    expect(UserNotification::where('user_id', $user->id)->where('display_mode', 'toast')->count())->toBe(0);
});

it('triggers sync on start from any authenticated page via the shell', function () {
    Queue::fake();

    $user = createGmailUser(lastSyncedAt: now()->subDays(3));

    $this->actingAs($user)
        ->get(route('settings.index'))
        ->assertOk()
        ->assertSee('Syncing your updates...');

    Queue::assertPushed(ProcessSyncGmail::class, 1);
    expect(Cache::has("sync_on_start:active:{$user->id}"))->toBeTrue();
});

it('does nothing for a freshly synced user', function () {
    Queue::fake();

    $user = createGmailUser(lastSyncedAt: now()->subMinutes(10));

    $this->actingAs($user)
        ->get(route('updates.index'))
        ->assertOk()
        ->assertDontSee('Syncing your updates...');

    Queue::assertNotPushed(ProcessSyncGmail::class);
    expect(Cache::has("sync_on_start:active:{$user->id}"))->toBeFalse();
});

it('does not dispatch sync while Gmail integration is not in done phase', function (string $phase) {
    Queue::fake();

    $user = createGmailUser(lastSyncedAt: null, phase: $phase);

    $this->actingAs($user)
        ->get(route('updates.index'))
        ->assertOk()
        ->assertDontSee('Syncing your updates...');

    Queue::assertNotPushed(ProcessSyncGmail::class);
    expect(Cache::has("sync_on_start:active:{$user->id}"))->toBeFalse();
})->with([
    'pending' => Integration::PHASE_PENDING,
    'connecting' => Integration::PHASE_CONNECTING,
    'extracting' => Integration::PHASE_EXTRACTING,
    'processing' => Integration::PHASE_PROCESSING,
    'finalizing' => Integration::PHASE_FINALIZING,
    'paused' => Integration::PHASE_PAUSED,
    'revoked' => Integration::PHASE_REVOKED,
    'failed' => Integration::PHASE_FAILED,
]);

it('does not dispatch sync when the Google token is invalid or requires reconnect', function (bool $valid, bool $reconnectRequired) {
    Queue::fake();

    $user = createGmailUser(
        lastSyncedAt: now()->subDays(3),
        phase: Integration::PHASE_DONE,
        tokenValid: $valid,
        reconnectRequired: $reconnectRequired,
    );

    $this->actingAs($user)
        ->get(route('updates.index'))
        ->assertOk()
        ->assertDontSee('Syncing your updates...');

    Queue::assertNotPushed(ProcessSyncGmail::class);
    expect(Cache::has("sync_on_start:active:{$user->id}"))->toBeFalse();
})->with([
    'invalid token' => [false, false],
    'reconnect required' => [true, true],
    'invalid and reconnect required' => [false, true],
]);

it('dispatches only once across two page loads for a stale user', function () {
    Queue::fake();

    $user = createGmailUser(lastSyncedAt: now()->subDays(3));

    $this->actingAs($user)
        ->get(route('updates.index'))
        ->assertOk()
        ->assertSee('Syncing your updates...');

    $this->actingAs($user)
        ->get(route('updates.index'))
        ->assertOk()
        ->assertSee('Syncing your updates...');

    Queue::assertPushed(ProcessSyncGmail::class, 1);
    expect(Cache::has("sync_on_start:active:{$user->id}"))->toBeTrue();
});

it('does not dispatch a second sync on reload within the cooldown window after a transient failure', function () {
    Queue::fake();

    $user = createGmailUser(lastSyncedAt: now()->subDays(3));

    $this->actingAs($user)
        ->get(route('updates.index'))
        ->assertOk()
        ->assertSee('Syncing your updates...');

    Queue::assertPushed(ProcessSyncGmail::class, 1);

    $failingExtractor = Mockery::mock(EmailExtractionService::class);
    $failingExtractor->shouldReceive('extractEmailsForUser')
        ->andThrow(new RuntimeException('Transient Gmail 503'));

    (new ProcessSyncGmail($user->id))->handle($failingExtractor);

    expect(Cache::has("sync_on_start:active:{$user->id}"))->toBeFalse();
    expect(UserNotification::where('user_id', $user->id)->where('display_mode', 'toast')->count())->toBe(0);

    // Reload within the 15-minute cooldown while last_synced_at is still stale.
    $this->actingAs($user)
        ->get(route('updates.index'))
        ->assertOk()
        ->assertDontSee('Syncing your updates...');

    Queue::assertPushed(ProcessSyncGmail::class, 1);
});

it('clears the syncing notice on ProcessSyncGmail early return when the user is missing', function () {
    $missingUserId = 999999;
    Cache::put("sync_on_start:active:{$missingUserId}", true, now()->addMinutes(5));

    $extractionService = Mockery::mock(EmailExtractionService::class);
    $extractionService->shouldNotReceive('extractEmailsForUser');

    (new ProcessSyncGmail($missingUserId))->handle($extractionService);

    expect(Cache::has("sync_on_start:active:{$missingUserId}"))->toBeFalse();
});

it('clears the syncing notice on ProcessSyncGmail early return when the Gmail integration is paused', function () {
    $user = createGmailUser(
        lastSyncedAt: now()->subDays(3),
        phase: Integration::PHASE_PAUSED,
    );

    Cache::put("sync_on_start:active:{$user->id}", true, now()->addMinutes(5));

    Livewire::actingAs($user)
        ->test(NotificationCenter::class)
        ->assertSee('Syncing your updates...');

    $extractionService = Mockery::mock(EmailExtractionService::class);
    $extractionService->shouldNotReceive('extractEmailsForUser');

    (new ProcessSyncGmail($user->id))->handle($extractionService);

    expect(Cache::has("sync_on_start:active:{$user->id}"))->toBeFalse();

    Livewire::actingAs($user)
        ->test(NotificationCenter::class)
        ->assertDontSee('Syncing your updates...');
});

it('clears the syncing notice on ProcessSyncGmail early return when the Gmail circuit breaker is open', function () {
    $user = createGmailUser(lastSyncedAt: now()->subDays(3));

    $breaker = new CircuitBreakerService('gmail-api');
    for ($i = 0; $i < CircuitBreakerService::CONSECUTIVE_THRESHOLD; $i++) {
        $breaker->recordFailure();
    }
    expect($breaker->isOpen())->toBeTrue();

    Cache::put("sync_on_start:active:{$user->id}", true, now()->addMinutes(5));

    Livewire::actingAs($user)
        ->test(NotificationCenter::class)
        ->assertSee('Syncing your updates...');

    $extractionService = Mockery::mock(EmailExtractionService::class);
    $extractionService->shouldNotReceive('extractEmailsForUser');

    (new ProcessSyncGmail($user->id))->handle($extractionService);

    expect(Cache::has("sync_on_start:active:{$user->id}"))->toBeFalse();

    Livewire::actingAs($user)
        ->test(NotificationCenter::class)
        ->assertDontSee('Syncing your updates...');
});

it('clears the syncing notice in ProcessSyncGmail::failed and preserves the reconnect alert when token is invalid', function () {
    $user = createGmailUser(
        lastSyncedAt: now()->subDays(3),
        phase: Integration::PHASE_DONE,
        tokenValid: false,
        reconnectRequired: true,
    );

    Cache::put("sync_on_start:active:{$user->id}", true, now()->addMinutes(5));

    (new ProcessSyncGmail($user->id))->failed(new GoogleReconnectRequiredException('Token expired'));

    expect(Cache::has("sync_on_start:active:{$user->id}"))->toBeFalse();

    $component = Livewire::actingAs($user)->test(NotificationCenter::class);
    $component->assertDontSee('Syncing your updates...');

    $alertTypes = collect($component->get('alerts'))->pluck('type')->all();
    expect($alertTypes)->toContain('integration.action_required');
});

it('dispatches once from integration:sync-if-stale and does not dispatch again on subsequent page load', function () {
    Queue::fake();

    $user = createGmailUser(lastSyncedAt: now()->subDays(3));

    $this->artisan('integration:sync-if-stale')->assertSuccessful();

    Queue::assertPushed(ProcessSyncGmail::class, 1);
    Queue::assertPushed(ProcessSyncGmail::class, function (ProcessSyncGmail $job) use ($user): bool {
        return $job->userId === $user->id
            && $job->queue === config('integrations.gmail.sync.queue', 'gmail-sync');
    });

    expect(Cache::has("sync_on_start:active:{$user->id}"))->toBeTrue();

    $this->actingAs($user)
        ->get(route('updates.index'))
        ->assertOk()
        ->assertSee('Syncing your updates...');

    Queue::assertPushed(ProcessSyncGmail::class, 1);
});

it('includes RSS sources inactive for more than 7 days during stale catch-up dispatch', function () {
    Queue::fake();

    $user = createGmailUser(lastSyncedAt: now()->subDays(3));

    $inactiveSource = Source::factory()->create([
        'source_type' => SourceType::Rss,
        'feed_url' => 'https://example.com/inactive-feed.xml',
        'last_activity_at' => now()->subDays(14),
    ]);

    UserSourceSetting::create([
        'user_id' => $user->id,
        'source_id' => $inactiveSource->id,
        'status' => 'active',
    ]);

    $disabledSource = Source::factory()->create([
        'source_type' => SourceType::Rss,
        'feed_url' => 'https://example.com/disabled-feed.xml',
        'last_activity_at' => now()->subDays(14),
    ]);

    UserSourceSetting::create([
        'user_id' => $user->id,
        'source_id' => $disabledSource->id,
        'status' => 'disabled',
    ]);

    $this->actingAs($user)
        ->get(route('updates.index'))
        ->assertOk();

    $capturedRssDispatchJob = null;

    Queue::assertPushed(SyncRssSourcesDispatchJob::class, 1);
    Queue::assertPushed(SyncRssSourcesDispatchJob::class, function (SyncRssSourcesDispatchJob $job) use (&$capturedRssDispatchJob): bool {
        $capturedRssDispatchJob = $job;

        return $job->queue === config('integrations.rss.sync.queue', 'rss-sync');
    });

    expect($capturedRssDispatchJob)->not->toBeNull();

    $capturedRssDispatchJob->handle();

    Queue::assertPushed(SyncRssFeedsJob::class, fn (SyncRssFeedsJob $job): bool => $job->source?->id === $inactiveSource->id);
    Queue::assertNotPushed(SyncRssFeedsJob::class, fn (SyncRssFeedsJob $job): bool => $job->source?->id === $disabledSource->id);
});

it('still skips RSS sources inactive for more than 7 days on a regular scheduled dispatch', function () {
    Queue::fake();

    $user = User::factory()->create();

    $inactiveSource = Source::factory()->create([
        'source_type' => SourceType::Rss,
        'feed_url' => 'https://example.com/regular-inactive-feed.xml',
        'last_activity_at' => now()->subDays(14),
    ]);

    UserSourceSetting::create([
        'user_id' => $user->id,
        'source_id' => $inactiveSource->id,
        'status' => 'active',
    ]);

    (new SyncRssSourcesDispatchJob)->handle();

    Queue::assertNotPushed(SyncRssFeedsJob::class, fn (SyncRssFeedsJob $job): bool => $job->source?->id === $inactiveSource->id);
});

it('has already cleared the syncing state when the completed event goes out', function () {
    $user = createGmailUser(lastSyncedAt: now()->subDays(3));
    Cache::put("sync_on_start:active:{$user->id}", true, now()->addMinutes(5));

    $activeWhenSent = [];
    Event::listen(SyncGmailCompleted::class, function () use (&$activeWhenSent, $user): void {
        $activeWhenSent[] = Cache::has("sync_on_start:active:{$user->id}");
    });

    (new ProcessSyncGmail($user->id))->handle(mockEmailExtractionResult(['processed' => 0, 'affected_sources' => []]));

    expect($activeWhenSent)->toBe([false]);
});

it('hides the syncing notice by itself after a few seconds, whether or not the sync ever finishes', function () {
    Queue::fake();

    $user = createGmailUser(lastSyncedAt: now()->subDays(3));

    $html = Livewire::actingAs($user)
        ->test(NotificationCenter::class)
        ->assertSee('Syncing your updates...')
        ->html();

    expect(html_entity_decode($html))->toContain('x-init="setTimeout(() => show = false, 3000)"');

    // Notices that wait for the reader do not hide themselves.
    app(NotificationService::class)->notify(
        userId: $user->id,
        type: 'integration.youtube.import.completed',
        message: 'YouTube synced',
        displayMode: 'notice',
        isDismissible: true,
    );
    Cache::forget("sync_on_start:active:{$user->id}");

    $html = Livewire::actingAs($user)
        ->test(NotificationCenter::class)
        ->assertSee('YouTube synced')
        ->assertDontSee('Syncing your updates...')
        ->html();

    expect($html)->not->toContain('setTimeout(() =&gt; show = false, 3000)');
});
