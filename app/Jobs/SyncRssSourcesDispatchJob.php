<?php

namespace App\Jobs;

use App\Enums\SourceType;
use App\Models\Source;
use App\Services\SyncOnStartService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

class SyncRssSourcesDispatchJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public function __construct(
        public bool $includeInactive = false,
    ) {}

    public function handle(): void
    {
        Cache::put(SyncOnStartService::RSS_LAST_DISPATCH_KEY, now()->toIso8601String(), now()->addDays(30));

        $normalCount = 0;
        $youtubeCount = 0;

        Source::where('source_type', SourceType::Rss)
            ->whereHas('userSettings', function ($query) {
                $query->where('status', '!=', 'disabled');
            })
            ->when(! $this->includeInactive, function ($query) {
                $query->where(function ($q) {
                    $q->whereNull('last_activity_at')
                        ->orWhere('last_activity_at', '>', now()->subDays(7));
                });
            })
            ->chunkById(100, function ($sources) use (&$normalCount, &$youtubeCount) {
                foreach ($sources as $source) {
                    $isYouTube = str_contains($source->feed_url, 'youtube.com');

                    if ($isYouTube) {
                        // Spread YouTube dispatches over 0-300s to avoid tarpitting
                        $delay = rand(0, 300);
                        $youtubeCount++;
                    } else {
                        // Stagger standard RSS feeds: 10s delay per 50 jobs
                        $delay = intdiv($normalCount, 50) * 10;
                        $normalCount++;
                    }

                    SyncRssFeedsJob::dispatch($source)
                        ->onQueue(config('integrations.rss.sync.queue', 'rss-sync'))
                        ->delay(now()->addSeconds($delay));
                }
            });

        Log::info("[RSS Dispatcher] Dispatched: {$normalCount} normal + {$youtubeCount} YouTube (staggered 0-300s).");
    }
}
