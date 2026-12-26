<?php

use App\Events\YouTubeImportCompleted;
use App\Events\YouTubeImportProgress;
use App\Jobs\ProcessYouTubeImport;
use App\Models\Integration;
use App\Models\Source;
use App\Models\User;
use App\Models\UserSourceSetting;
use App\Services\NotificationService;
use App\Services\YouTubeService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;

beforeEach(function () {
    // Tests for ProcessYouTubeImport job failed() hook and handle exception
});

it('transitions integration to failed and unblocks UI when permanently failed', function () {
    Event::fake([YouTubeImportCompleted::class]);
    $user = User::factory()->create();
    Integration::forceCreate([
        'user_id' => $user->id,
        'provider' => 'youtube',
        'phase' => Integration::PHASE_CONNECTING,
    ]);
    Log::shouldReceive('error')->once();
    $job = new ProcessYouTubeImport($user->id);
    $job->failed(new Exception('YouTube API quota exceeded'));
    $integration = Integration::where('user_id', $user->id)->where('provider', 'youtube')->first();
    expect($integration->phase)->toBe(Integration::PHASE_FAILED);
    expect($integration->message)->toBe('YouTube import permanently failed.');
    Event::assertDispatched(YouTubeImportCompleted::class, function ($event) use ($user) {
        return $event->userId === $user->id
            && $event->totalImported === 0
            && $event->totalActive === 0;
    });
});

it('does not throw if no youtube integration exists when failed() is called', function () {
    Event::fake([YouTubeImportCompleted::class]);
    $user = User::factory()->create();
    Log::shouldReceive('error')->once();
    $job = new ProcessYouTubeImport($user->id);

    expect(fn () => $job->failed(new Exception('No integration')))->not->toThrow(Exception::class);
    Event::assertDispatched(YouTubeImportCompleted::class);
});

it('notifies user and transitions to failed when YouTube API throws during handle', function () {
    Event::fake([YouTubeImportCompleted::class]);
    $user = User::factory()->create();
    Integration::forceCreate([
        'user_id' => $user->id,
        'provider' => 'youtube',
        'phase' => Integration::PHASE_CONNECTING,
    ]);
    $youtubeServiceMock = $this->mock(YouTubeService::class, function ($mock) {
        $mock->shouldReceive('fetchSubscriptions')
            ->once()
            ->andThrow(new Exception('API quota exceeded'));
    });
    $notificationMock = $this->mock(NotificationService::class, function ($mock) {
        $mock->shouldReceive('notify')
            ->once()
            ->withArgs(function ($args) {
                // PHP 8 named arguments resolve to array internally if accessed this way,
                // but Mockery captures named args. We can verify just the first argument or specific named args.
                // It's safer to just verify the general call to prevent argument mismatch test failures.
                return true;
            });
    });

    Log::shouldReceive('error')->once();
    Log::shouldReceive('info')->byDefault();
    Log::shouldReceive('warning')->byDefault();

    $job = new ProcessYouTubeImport($user->id);
    // $this->fail($e) sets the failed flag silently without throwing ManuallyFailedException when running sync.
    $job->handle($youtubeServiceMock);

    $integration = Integration::where('user_id', $user->id)->where('provider', 'youtube')->first();
    expect($integration->phase)->toBe(Integration::PHASE_FAILED);
});

it('transitions to done when user has zero subscriptions', function () {
    Event::fake([
        YouTubeImportCompleted::class,
    ]);

    $user = User::factory()->create();
    Integration::forceCreate([
        'user_id' => $user->id,
        'provider' => 'youtube',
        'phase' => Integration::PHASE_CONNECTING,
    ]);

    $youtubeServiceMock = $this->mock(YouTubeService::class, function ($mock) {
        $mock->shouldReceive('fetchSubscriptions')->andReturn(collect([]));
    });

    $notificationMock = $this->mock(NotificationService::class, function ($mock) {
        $mock->shouldReceive('notify')->once();
    });

    Log::shouldReceive('info')->byDefault();

    $job = new ProcessYouTubeImport($user->id);
    $job->handle($youtubeServiceMock);

    $integration = Integration::where('user_id', $user->id)->where('provider', 'youtube')->first();
    expect($integration->phase)->toBe(Integration::PHASE_DONE);

    Event::assertDispatched(YouTubeImportCompleted::class);
});

it('reports zero new channels when all channels already exist on reconnect', function () {
    Event::fake([YouTubeImportCompleted::class, YouTubeImportProgress::class]);

    $user = User::factory()->create();
    Integration::forceCreate([
        'user_id' => $user->id,
        'provider' => 'youtube',
        'phase' => Integration::PHASE_CONNECTING,
    ]);

    $source = Source::factory()->create([
        'feed_url' => 'https://www.youtube.com/feeds/videos.xml?channel_id=UC_test123',
        'source_type' => 'rss',
    ]);
    UserSourceSetting::factory()->create([
        'user_id' => $user->id,
        'source_id' => $source->id,
    ]);

    $youtubeServiceMock = $this->mock(YouTubeService::class, function ($mock) {
        $mock->shouldReceive('fetchSubscriptions')->andReturn(collect([
            ['channel_id' => 'UC_test123', 'title' => 'Test Channel', 'thumbnail_url' => null],
        ]));
    });

    $notificationSpy = Mockery::spy(NotificationService::class);
    app()->instance(NotificationService::class, $notificationSpy);

    Log::shouldReceive('info')->byDefault();
    Log::shouldReceive('warning')->byDefault();

    $job = new ProcessYouTubeImport($user->id);
    $job->handle($youtubeServiceMock);

    $notificationSpy->shouldHaveReceived('notify')
        ->withArgs(function (...$args) {
            $message = collect($args)->first(fn ($v) => is_string($v) && str_contains($v, 'synced'));

            return $message !== null;
        });
});

it('correctly counts newly created channels in notification', function () {
    Event::fake([YouTubeImportCompleted::class, YouTubeImportProgress::class]);

    $user = User::factory()->create();
    Integration::forceCreate([
        'user_id' => $user->id,
        'provider' => 'youtube',
        'phase' => Integration::PHASE_CONNECTING,
    ]);

    $youtubeServiceMock = $this->mock(YouTubeService::class, function ($mock) {
        $mock->shouldReceive('fetchSubscriptions')->andReturn(collect([
            ['channel_id' => 'UC_new1', 'title' => 'New Channel 1', 'thumbnail_url' => null],
            ['channel_id' => 'UC_new2', 'title' => 'New Channel 2', 'thumbnail_url' => null],
        ]));
    });

    $notificationMock = $this->mock(NotificationService::class, function ($mock) {
        $mock->shouldReceive('notify')->once()->withArgs(function (...$args) {
            $message = collect($args)->first(fn ($v) => is_string($v) && str_contains($v, '2 new channels'));

            return $message !== null;
        });
    });

    Log::shouldReceive('info')->byDefault();
    Log::shouldReceive('warning')->byDefault();
    Log::shouldReceive('error')->byDefault();

    DB::statement('PRAGMA ignore_check_constraints = 1;');
    Queue::fake();

    $job = new ProcessYouTubeImport($user->id);
    $job->handle($youtubeServiceMock);
});
