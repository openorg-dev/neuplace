<?php

use App\Enums\SourceOrigin;
use App\Models\Source;
use App\View\Components\Avatar;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

const CHANNEL_DOMAIN = 'youtube.com/channel/UCabc123';

beforeEach(function () {
    Storage::fake('public');
    Http::fake();
    // Installs that already looked the favicon up still have it cached.
    Cache::put('favicon_'.CHANNEL_DOMAIN, 'data:image/png;base64,LOGO', now()->addDay());
});

it('goes from channel icon to initials after the cleanup and back after a refresh', function () {
    $channel = Source::factory()->create([
        'origin' => SourceOrigin::YouTube,
        'primary_domain' => CHANNEL_DOMAIN,
        'youtube_refreshed_at' => now()->subDays(31),
    ]);
    $icon = "/source-icons/{$channel->id}.jpg";
    $channel->update(['source_icon' => $icon]);
    expect($channel->avatar_url)->toBe($icon);

    $this->artisan('youtube:prune-stale-channels')->assertSuccessful();
    $channel->refresh();
    expect($channel->avatar_url)->toBeNull();

    $html = Blade::render('<x-sources.meta :source="$source" :name="$source->source_name" :domain="$source->primary_domain" />', ['source' => $channel]);
    expect($html)->not->toContain('base64,LOGO');

    $channel->update(['source_icon' => $icon]);
    expect($channel->avatar_url)->toBe($icon);
});

it('does not look up a favicon for channels, but still does for other sites', function () {
    Cache::flush();

    Avatar::preloadFavicons([CHANNEL_DOMAIN, 'youtube.com', 'example.com']);

    expect(Cache::has('favicon_'.CHANNEL_DOMAIN))->toBeFalse()
        ->and(Cache::has('favicon_youtube.com'))->toBeTrue()
        ->and(Cache::has('favicon_example.com'))->toBeTrue();
});
