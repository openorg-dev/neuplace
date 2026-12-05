<?php

declare(strict_types=1);

use App\Jobs\ClassifySourceJob;
use App\Jobs\FetchFeedMetadataJob;
use App\Jobs\ProcessSourceMetaJob;
use App\Jobs\ProcessYouTubeImport;
use App\Jobs\SyncUserYouTubeSubscriptionsJob;
use App\Models\Source;
use App\Models\User;
use App\Models\UserSourceSetting;
use App\Services\NotificationService;
use App\Services\RssExtractionService;
use App\Services\YouTubeService;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;

// Tests classification dispatch across email, YouTube, and RSS paths.
const TRIGGER_TEST_CHANNEL_FEED = 'https://www.youtube.com/feeds/videos.xml?channel_id=UCXuqSBlHAE6Xw-yeJA0Tunw';

beforeEach(function () {
    Event::fake();
    Bus::fake();

    // SQLite's CHECK constraint on UserSourceSetting.status rejects 'inactive'.
    if (in_array(config('database.default'), ['sqlite', 'testing'], true)) {
        DB::statement('PRAGMA ignore_check_constraints = 1;');
    }
});

function triggerTestUser(bool $optedIn): User
{
    return User::factory()->create([
        'preferences' => $optedIn ? ['auto_tagging' => true] : [],
    ]);
}

function triggerTestYouTube(): YouTubeService
{
    $youtube = Mockery::mock(YouTubeService::class);
    $youtube->shouldReceive('fetchSubscriptions')->andReturn(collect([[
        'channel_id' => 'UCXuqSBlHAE6Xw-yeJA0Tunw',
        'title' => 'Linus Tech Tips',
        'description' => 'Tech can be complicated; we try to make it easy.',
        'thumbnail_url' => null,
    ]]));

    return $youtube;
}

function runTriggerTestFeedJob(Source $source): void
{
    $rss = Mockery::mock(RssExtractionService::class);
    $rss->shouldReceive('getMetadata')->andReturn([
        'title' => 'A List Apart',
        'site_url' => 'https://alistapart.com',
        'description' => 'Articles for people who make web sites.',
    ]);

    $notifications = Mockery::mock(NotificationService::class);
    $notifications->shouldReceive('notify')->andReturnNull();

    (new FetchFeedMetadataJob($source))->handle($rss, $notifications);
}

it('classifies a channel that arrives in the first YouTube import', function () {
    $user = triggerTestUser(optedIn: true);

    (new ProcessYouTubeImport($user->id))->handle(triggerTestYouTube());

    Bus::assertDispatched(
        ClassifySourceJob::class,
        fn (ClassifySourceJob $job) => $job->triggeredByUserId === $user->id
    );
});

it('classifies a channel that arrives in the daily YouTube sync', function () {
    $user = triggerTestUser(optedIn: true);

    (new SyncUserYouTubeSubscriptionsJob($user->id))->handle(triggerTestYouTube());

    Bus::assertDispatched(
        ClassifySourceJob::class,
        fn (ClassifySourceJob $job) => $job->triggeredByUserId === $user->id
    );
});

it('sends nothing to the provider for a user who has not opted in', function () {
    $user = triggerTestUser(optedIn: false);

    (new ProcessYouTubeImport($user->id))->handle(triggerTestYouTube());

    Bus::assertNotDispatched(ClassifySourceJob::class);
});

it('leaves an already classified channel alone on the next sync', function () {
    $user = triggerTestUser(optedIn: true);

    Source::factory()->create([
        'feed_url' => TRIGGER_TEST_CHANNEL_FEED,
        'source_name' => 'Linus Tech Tips',
        'topic' => 'software_development',
        'status_tagging' => Source::STATUS_SUCCESS,
    ]);

    (new SyncUserYouTubeSubscriptionsJob($user->id))->handle(triggerTestYouTube());

    Bus::assertNotDispatched(ClassifySourceJob::class);
});

it('classifies a newly added RSS feed on behalf of a follower who opted in', function () {
    $user = triggerTestUser(optedIn: true);
    $source = Source::factory()->create([
        'feed_url' => 'https://alistapart.com/main/feed',
        'description' => null,
    ]);

    UserSourceSetting::create([
        'user_id' => $user->id,
        'source_id' => $source->id,
        'status' => 'active',
        'is_favorite' => false,
    ]);

    runTriggerTestFeedJob($source);

    Bus::assertDispatched(
        ClassifySourceJob::class,
        fn (ClassifySourceJob $job) => $job->sourceId === $source->id
            && $job->triggeredByUserId === $user->id
    );
});

it('does not classify an RSS feed when no follower has opted in', function () {
    $user = triggerTestUser(optedIn: false);
    $source = Source::factory()->create([
        'feed_url' => 'https://alistapart.com/main/feed',
        'description' => null,
    ]);

    UserSourceSetting::create([
        'user_id' => $user->id,
        'source_id' => $source->id,
        'status' => 'active',
        'is_favorite' => false,
    ]);

    runTriggerTestFeedJob($source);

    Bus::assertNotDispatched(ClassifySourceJob::class);
});

/**
 * Email sources with an unresolved domain should still be classified when a sender name is present.
 */
it('still classifies an email source whose domain could not be resolved', function () {
    $user = triggerTestUser(optedIn: true);
    $source = Source::factory()->create(['source_name' => 'Stratechery']);

    (new ProcessSourceMetaJob($user->id, $source->id, null))->handle();

    expect($source->fresh()->status_meta)->toBe('failed');

    Bus::assertDispatched(
        ClassifySourceJob::class,
        fn (ClassifySourceJob $job) => $job->sourceId === $source->id
            && $job->triggeredByUserId === $user->id
    );
});

it('reclassifies a channel left without a topic once its description arrives', function () {
    $user = triggerTestUser(optedIn: true);

    Source::factory()->create([
        'feed_url' => TRIGGER_TEST_CHANNEL_FEED,
        'source_name' => 'Linus Tech Tips',
        'description' => null,
        'topic' => null,
        'status_tagging' => Source::STATUS_SUCCESS,
    ]);

    (new SyncUserYouTubeSubscriptionsJob($user->id))->handle(triggerTestYouTube());

    Bus::assertDispatched(ClassifySourceJob::class, fn ($job) => $job->force === true);
});

it('does not reclassify a topicless channel whose description did not change', function () {
    $user = triggerTestUser(optedIn: true);

    Source::factory()->create([
        'feed_url' => TRIGGER_TEST_CHANNEL_FEED,
        'source_name' => 'Linus Tech Tips',
        'description' => 'Tech can be complicated; we try to make it easy.',
        'topic' => null,
        'status_tagging' => Source::STATUS_SUCCESS,
    ]);

    (new SyncUserYouTubeSubscriptionsJob($user->id))->handle(triggerTestYouTube());

    Bus::assertNotDispatched(ClassifySourceJob::class);
});
