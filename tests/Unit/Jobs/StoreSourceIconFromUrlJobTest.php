<?php

use App\Jobs\StoreSourceIconFromUrlJob;
use App\Models\Source;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('public');
});

it('goes to the icons queue, which only the container with the served disk consumes', function () {
    Queue::fake();

    StoreSourceIconFromUrlJob::dispatch(1, 'https://yt3.ggpht.com/icon.jpg');

    Queue::assertPushedOn('icons', StoreSourceIconFromUrlJob::class);
});

it('does not download again when the file is already on disk, whatever the database says', function () {
    Http::fake();
    $source = Source::factory()->create(['source_icon' => 'https://yt3.ggpht.com/icon.jpg']);
    Storage::disk('public')->put("source-icons/{$source->id}.jpg", 'existing');

    (new StoreSourceIconFromUrlJob($source->id, 'https://yt3.ggpht.com/icon.jpg'))->handle();

    Http::assertNothingSent();
    expect(Storage::disk('public')->get("source-icons/{$source->id}.jpg"))->toBe('existing');
});
