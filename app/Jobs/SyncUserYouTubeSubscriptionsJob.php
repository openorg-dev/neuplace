<?php

namespace App\Jobs;

use App\Enums\SourceOrigin;
use App\Events\Cache\SourcesChanged;
use App\Helpers\SourceDescription;
use App\Models\Source;
use App\Models\UserSourceSetting;
use App\Services\NotificationService;
use App\Services\Tagging\SourceClassificationDispatcher;
use App\Services\YouTubeService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

class SyncUserYouTubeSubscriptionsJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $userId;

    public function __construct(int $userId)
    {
        $this->userId = $userId;
    }

    public function handle(YouTubeService $youtubeService): void
    {
        Log::info("Starting background YouTube sync for user {$this->userId}");

        try {
            $subscriptions = $youtubeService->fetchSubscriptions($this->userId);

            if ($subscriptions->isEmpty()) {
                return;
            }

            $newChannels = [];

            // Check opt-in once per sync rather than per channel; the job itself still checks at runtime.
            $classificationEnabled = SourceClassificationDispatcher::hasOptedIn($this->userId);

            foreach ($subscriptions as $channel) {
                try {
                    $channelId = $channel['channel_id'];
                    $feedUrl = "https://www.youtube.com/feeds/videos.xml?channel_id={$channelId}";

                    $channelDescription = SourceDescription::clean($channel['description'] ?? null);

                    $source = Source::updateOrCreate(
                        ['feed_url' => $feedUrl],
                        [
                            'source_type' => 'rss',
                            'origin' => SourceOrigin::YouTube,
                            'source_name' => $channel['title'],
                            'slug' => Source::youtubeSlug($channel['title'], $channelId),
                            'primary_domain' => "youtube.com/channel/{$channelId}",
                            'youtube_refreshed_at' => now(),
                        ]
                    );

                    // Sync description to match YouTube's current state (clears local description if removed).
                    $descriptionChanged = $source->description !== $channelDescription;
                    if ($descriptionChanged) {
                        $source->update(['description' => $channelDescription]);
                    }

                    // Refresh icon copy on every sync without overwriting the local path in DB.
                    $thumbnailUrl = $channel['thumbnail_url'] ?? null;
                    if ($thumbnailUrl && str_contains($thumbnailUrl, 'yt3.ggpht.com')) {
                        if (! $source->source_icon) {
                            $source->update(['source_icon' => $thumbnailUrl]);
                        }
                        StoreSourceIconFromUrlJob::dispatch($source->id, $thumbnailUrl, refresh: true);
                    }

                    $setting = UserSourceSetting::firstOrCreate(
                        [
                            'user_id' => $this->userId,
                            'source_id' => $source->id,
                        ],
                        [
                            'status' => 'inactive',
                            'is_pinned' => false,
                        ]
                    );

                    if ($setting->wasRecentlyCreated) {
                        $newChannels[] = $channel['title'];
                    }

                    // Classify based on the source's current tag state, regardless of whether the channel is new or existing.
                    if ($classificationEnabled) {
                        $descriptionChanged
                            ? SourceClassificationDispatcher::dispatchForNewDescription($source, $this->userId)
                            : SourceClassificationDispatcher::dispatchFor($source, $this->userId);
                    }
                } catch (\Exception $e) {
                    Log::warning("Skipped a YouTube channel sync for user {$this->userId} due to error: ".$e->getMessage());
                }
            }

            $newSubscriptionsCount = count($newChannels);
            Log::info("Background YouTube sync completed for user {$this->userId}. New channels: {$newSubscriptionsCount}");

            if ($newSubscriptionsCount > 0) {
                SourcesChanged::dispatch($this->userId);

                $channelNames = array_slice($newChannels, 0, 5);
                $remaining = max(0, $newSubscriptionsCount - 5);

                Cache::put(
                    "user_{$this->userId}_youtube_discoveries_v1",
                    [
                        'count' => $newSubscriptionsCount,
                        'names' => $channelNames,
                        'remaining' => $remaining,
                        'discovered_at' => now()->toIso8601String(),
                    ],
                    now()->addHours(48)
                );

                app(NotificationService::class)->notify(
                    userId: $this->userId,
                    type: 'integration.youtube.import.completed',
                    message: "{$newSubscriptionsCount} new channels discovered",
                    meta: ['description' => 'We found new YouTube subscriptions and added them. You will see them in your feed when a new update arrives.'],
                    dedupKey: 'youtube_daily_sync_completed_'.$this->userId.'_'.date('Y-m-d'),
                    displayMode: 'notice',
                    isDismissible: true
                );
            }

        } catch (\Exception $e) {
            Log::error("Background YouTube sync failed for user {$this->userId}: ".$e->getMessage());
        }
    }
}
