<?php

use App\Enums\SourceType;
use App\Jobs\SyncRssFeedsJob;
use App\Models\ExtractedEmail;
use App\Models\Source;
use App\Models\User;
use App\Models\UserSourceSetting;
use App\Services\RssExtractionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

it('cleans RSS subjects only for subscribers who enabled clean subjects', function () {
    $source = Source::factory()->create([
        'source_type' => SourceType::Rss,
        'feed_url' => 'https://example.com/feed.xml',
    ]);

    $cleaner = User::factory()->create(['preferences' => ['clean_subjects' => true]]);
    $keeper = User::factory()->create(['preferences' => ['clean_subjects' => false]]);

    foreach ([$cleaner, $keeper] as $user) {
        UserSourceSetting::factory()->create([
            'user_id' => $user->id,
            'source_id' => $source->id,
            'status' => 'active',
            'created_at' => now()->subWeek(),
        ]);
    }

    $pubDate = now()->subHour()->toRfc2822String();
    Http::fake(['example.com/*' => Http::response(
        "<?xml version=\"1.0\"?><rss version=\"2.0\"><channel><title>Feed</title><link>https://example.com</link>
        <item><title>🌦️ Tera Holding'e operasyon</title><link>https://example.com/a</link><guid>a-1</guid><pubDate>{$pubDate}</pubDate></item>
        </channel></rss>",
        200,
        ['Content-Type' => 'application/xml'],
    )]);

    (new SyncRssFeedsJob($source))->handle(app(RssExtractionService::class));

    expect(ExtractedEmail::where('user_id', $cleaner->id)->value('subject'))->toBe("Tera Holding'e operasyon")
        ->and(ExtractedEmail::where('user_id', $keeper->id)->value('subject'))->toBe("🌦️ Tera Holding'e operasyon");
});
