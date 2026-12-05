<?php

declare(strict_types=1);

use App\Jobs\FetchFeedMetadataJob;
use App\Models\Source;
use App\Services\NotificationService;
use App\Services\RssExtractionService;

function feedMetadata(?string $description): array
{
    return [
        'title' => 'A List Apart',
        'site_url' => 'https://alistapart.com',
        'description' => $description,
    ];
}

function runFeedMetadataJob(Source $source, ?string $description): void
{
    $rss = Mockery::mock(RssExtractionService::class);
    $rss->shouldReceive('getMetadata')->andReturn(feedMetadata($description));

    $notifications = Mockery::mock(NotificationService::class);
    $notifications->shouldReceive('notify')->andReturnNull();

    (new FetchFeedMetadataJob($source))->handle($rss, $notifications);
}

it('stores the description the feed gives about itself', function () {
    $source = Source::factory()->create(['feed_url' => 'https://alistapart.com/main/feed', 'description' => null]);

    runFeedMetadataJob($source, 'Articles for people who make web sites.');

    expect($source->fresh()->description)->toBe('Articles for people who make web sites.');
});

it('does not overwrite a description the source already has', function () {
    $source = Source::factory()->create([
        'feed_url' => 'https://alistapart.com/main/feed',
        'description' => 'A description written by a person',
    ]);

    runFeedMetadataJob($source, 'Articles for people who make web sites.');

    expect($source->fresh()->description)->toBe('A description written by a person');
});

it('leaves the description alone when the feed offers none', function () {
    $source = Source::factory()->create(['feed_url' => 'https://example.com/feed', 'description' => null]);

    runFeedMetadataJob($source, null);

    expect($source->fresh()->description)->toBeNull();
});
