<?php

declare(strict_types=1);

use App\Jobs\ProcessYouTubeImport;
use App\Jobs\StoreSourceIconFromUrlJob;
use App\Jobs\SyncUserYouTubeSubscriptionsJob;
use App\Models\Source;
use App\Models\User;
use App\Services\YouTubeService;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Event;

beforeEach(function () {
    Event::fake();
    Bus::fake();
    $this->user = User::factory()->create();
});

function importChannel(User $user, ?string $description): void
{
    $youtube = Mockery::mock(YouTubeService::class);
    $youtube->shouldReceive('fetchSubscriptions')->andReturn(collect([[
        'channel_id' => 'UCXuqSBlHAE6Xw-yeJA0Tunw',
        'title' => 'Linus Tech Tips',
        'description' => $description,
        'thumbnail_url' => null,
    ]]));

    (new ProcessYouTubeImport($user->id))->handle($youtube);
}

it('keeps the channel description that the import already had in hand', function () {
    importChannel($this->user, 'Tech can be complicated; we try to make it easy.');

    expect(Source::where('source_name', 'Linus Tech Tips')->first()?->description)
        ->toBe('Tech can be complicated; we try to make it easy.');
});

it('cleans the channel description on the way in', function () {
    importChannel($this->user, "<b>Tech</b> reviews.\n\n   Daily.");

    expect(Source::where('source_name', 'Linus Tech Tips')->first()?->description)
        ->toBe('Tech reviews. Daily.');
});

it('erases our copy of the description when the channel no longer has one', function () {
    Source::factory()->create([
        'feed_url' => 'https://www.youtube.com/feeds/videos.xml?channel_id=UCXuqSBlHAE6Xw-yeJA0Tunw',
        'source_name' => 'Linus Tech Tips',
        'description' => 'Existing description',
    ]);

    importChannel($this->user, null);

    expect(Source::where('source_name', 'Linus Tech Tips')->first()?->description)
        ->toBeNull();
});

it('records when the channel data was last refreshed from YouTube', function () {
    $this->travelTo(now()->startOfSecond());

    importChannel($this->user, 'Tech reviews.');

    expect(Source::where('source_name', 'Linus Tech Tips')->first()?->youtube_refreshed_at?->equalTo(now()))
        ->toBeTrue();
});

it('records the refresh on the daily subscription sync too', function () {
    $this->travelTo(now()->startOfSecond());

    $youtube = Mockery::mock(YouTubeService::class);
    $youtube->shouldReceive('fetchSubscriptions')->andReturn(collect([[
        'channel_id' => 'UCXuqSBlHAE6Xw-yeJA0Tunw',
        'title' => 'Linus Tech Tips',
        'description' => 'Tech reviews.',
        'thumbnail_url' => null,
    ]]));

    (new SyncUserYouTubeSubscriptionsJob($this->user->id))->handle($youtube);

    expect(Source::where('source_name', 'Linus Tech Tips')->first()?->youtube_refreshed_at?->equalTo(now()))
        ->toBeTrue();
});

function syncChannel(User $user, ?string $description, ?string $thumbnail = 'https://yt3.ggpht.com/abc=s88'): void
{
    $youtube = Mockery::mock(YouTubeService::class);
    $youtube->shouldReceive('fetchSubscriptions')->andReturn(collect([[
        'channel_id' => 'UCXuqSBlHAE6Xw-yeJA0Tunw',
        'title' => 'Linus Tech Tips',
        'description' => $description,
        'thumbnail_url' => $thumbnail,
    ]]));

    (new SyncUserYouTubeSubscriptionsJob($user->id))->handle($youtube);
}

it('refreshes the stored icon copy on every sync, not only for new subscriptions', function () {
    syncChannel($this->user, 'Tech reviews.');
    syncChannel($this->user, 'Tech reviews.');

    Bus::assertDispatchedTimes(
        StoreSourceIconFromUrlJob::class,
        2,
    );
    Bus::assertDispatched(StoreSourceIconFromUrlJob::class, fn ($job) => $job->refresh === true);
});

it('does not overwrite a local icon path with the YouTube URL on sync', function () {
    syncChannel($this->user, 'Tech reviews.');
    $source = Source::where('source_name', 'Linus Tech Tips')->first();
    $source->update(['source_icon' => "/source-icons/{$source->id}.jpg"]);

    syncChannel($this->user, 'Tech reviews.');

    expect($source->fresh()->source_icon)->toBe("/source-icons/{$source->id}.jpg");
});

it('erases the description on sync when the channel removed it', function () {
    syncChannel($this->user, 'Tech reviews.');
    syncChannel($this->user, '');

    expect(Source::where('source_name', 'Linus Tech Tips')->first()?->description)->toBeNull();
});
