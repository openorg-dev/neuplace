<?php

use App\Enums\SourceOrigin;
use App\Models\Source;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('public');
});

function youtubeChannel(?int $refreshedDaysAgo): Source
{
    return Source::factory()->create([
        'origin' => SourceOrigin::YouTube,
        'description' => 'Channel description',
        'source_icon' => 'https://yt3.ggpht.com/icon.jpg',
        'youtube_refreshed_at' => $refreshedDaysAgo === null ? null : now()->subDays($refreshedDaysAgo),
    ]);
}

it('clears channel data and the stored icon once nobody has refreshed it for 30 days', function () {
    $stale = youtubeChannel(31);
    Storage::disk('public')->put("source-icons/{$stale->id}.jpg", 'img');

    $this->artisan('youtube:prune-stale-channels')->assertSuccessful();

    $stale->refresh();
    expect($stale->description)->toBeNull()
        ->and($stale->source_icon)->toBeNull()
        ->and($stale->source_name)->not->toBeNull();
    Storage::disk('public')->assertMissing("source-icons/{$stale->id}.jpg");
});

it('treats a channel with no refresh time as stale', function () {
    $unknown = youtubeChannel(null);

    $this->artisan('youtube:prune-stale-channels')->assertSuccessful();

    expect($unknown->refresh()->description)->toBeNull();
});

it('keeps recently refreshed channels and non-YouTube sources', function () {
    $fresh = youtubeChannel(29);
    $manual = Source::factory()->create([
        'origin' => SourceOrigin::Manual,
        'description' => 'A blog',
    ]);

    $this->artisan('youtube:prune-stale-channels')->assertSuccessful();

    expect($fresh->refresh()->description)->toBe('Channel description')
        ->and($manual->refresh()->description)->toBe('A blog');
});

it('only counts on a dry run', function () {
    $stale = youtubeChannel(40);

    $this->artisan('youtube:prune-stale-channels --dry-run')
        ->expectsOutputToContain('Would clear 1')
        ->assertSuccessful();

    expect($stale->refresh()->description)->toBe('Channel description');
});

it('is scheduled daily', function () {
    $events = collect(app(Schedule::class)->events());

    expect($events->contains(fn ($event) => str_contains($event->command ?? '', 'youtube:prune-stale-channels')))->toBeTrue();
});
