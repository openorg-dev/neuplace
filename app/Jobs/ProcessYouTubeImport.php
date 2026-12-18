<?php

namespace App\Jobs;

use App\Events\Cache\SourcesChanged;
use App\Events\YouTubeImportCompleted;
use App\Models\Source;
use App\Models\UserSourceSetting;
use App\Services\Tagging\SourceClassificationDispatcher;
use App\Services\YouTubeService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class ProcessYouTubeImport implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $userId;

    public int $timeout = 300;

    public int $tries = 3;

    /**
     * Create a new job instance.
     */
    public function __construct(int $userId)
    {
        $this->userId = $userId;
    }

    /**
     * Execute the job.
     */
    public function handle(YouTubeService $youtubeService): void
    {
        Log::info("Starting ProcessYouTubeImport for user {$this->userId}");

        try {
            // 1. Fetch all subscriptions from YouTube API
            $subscriptions = $youtubeService->fetchSubscriptions($this->userId);
            $totalImported = $subscriptions->count();
            $totalActive = 0;

            if ($totalImported === 0) {
                $integration = \App\Models\Integration::where('user_id', $this->userId)
                    ->where('provider', 'youtube')->first();
                if ($integration) {
                    try {
                        $integration->transitionTo(\App\Models\Integration::PHASE_DONE, 'No subscriptions found.');
                    } catch (\App\Exceptions\InvalidIntegrationTransitionException $e) {
                        Log::warning('Phase transition skipped: '.$e->getMessage());
                    }
                }

                app(\App\Services\NotificationService::class)->notify(
                    userId: $this->userId,
                    type: 'integration.youtube.import.completed',
                    message: 'YouTube synced — no subscriptions',
                    meta: ['description' => 'We found no subscriptions in your YouTube account.'],
                    dedupKey: 'youtube_import_completed_'.$this->userId,
                    displayMode: 'notice',
                    isDismissible: true
                );

                event(new YouTubeImportCompleted($this->userId, 0, 0));

                return;
            }

            $processedCount = 0;
            $newChannelsAdded = 0;

            // Check opt-in once per import rather than per channel; the job itself still checks at runtime.
            $classificationEnabled = SourceClassificationDispatcher::hasOptedIn($this->userId);

            // Broadcast initial saving state
            event(new \App\Events\YouTubeImportProgress($this->userId, 'saving', 0, $totalImported));

            foreach ($subscriptions as $channel) {
                try {
                    $channelId = $channel['channel_id'];
                    $feedUrl = "https://www.youtube.com/feeds/videos.xml?channel_id={$channelId}";

                    // 2. Upsert Source (source_icon is managed separately below)
                    $channelDescription = \App\Helpers\SourceDescription::clean($channel['description'] ?? null);

                    $source = Source::updateOrCreate(
                        ['feed_url' => $feedUrl],
                        [
                            'source_type' => 'rss',
                            'origin' => \App\Enums\SourceOrigin::YouTube,
                            'source_name' => $channel['title'],
                            'slug' => \App\Models\Source::youtubeSlug($channel['title'], $channelId),
                            'primary_domain' => "youtube.com/channel/{$channelId}",
                            'youtube_refreshed_at' => now(),
                            // We no longer track initial last_activity_at here
                        ]
                    );

                    // Sync description to match YouTube's current state (clears local description if removed).
                    $descriptionChanged = $source->description !== $channelDescription;
                    if ($descriptionChanged) {
                        $source->update(['description' => $channelDescription]);
                    }

                    // 3. Upsert UserSourceSetting as strictly INACTIVE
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
                        $newChannelsAdded++;
                    }

                    // 4. Manage source_icon: check actual file existence on disk rather than relying on DB state.
                    $thumbnailUrl = $channel['thumbnail_url'] ?? null;
                    $localPath = "source-icons/{$source->id}.jpg";
                    $hasLocalFile = \Storage::disk('public')->exists($localPath);

                    if ($hasLocalFile) {
                        // File exists on disk: restore local path in DB
                        $correctUrl = "/source-icons/{$source->id}.jpg";
                        if ($source->source_icon !== $correctUrl) {
                            $source->update(['source_icon' => $correctUrl]);
                        }
                    } elseif ($thumbnailUrl && ! $source->source_icon) {
                        // File missing: temporarily store yt3 URL until the icon job writes the local file
                        $source->update(['source_icon' => $thumbnailUrl]);
                    }

                    // Refresh icon copy on every import (30-day rule).
                    if ($thumbnailUrl) {
                        StoreSourceIconFromUrlJob::dispatch($source->id, $thumbnailUrl, refresh: true);
                    }

                    // Queue classification after description is saved, skipping already-tagged sources.
                    if ($classificationEnabled) {
                        $descriptionChanged
                            ? SourceClassificationDispatcher::dispatchForNewDescription($source, $this->userId)
                            : SourceClassificationDispatcher::dispatchFor($source, $this->userId);
                    }

                    $processedCount++;

                    // Broadcast progress every 10 channels to avoid spamming pusher
                    if ($processedCount % 10 === 0 || $processedCount === $totalImported) {
                        event(new \App\Events\YouTubeImportProgress($this->userId, 'saving', $processedCount, $totalImported));
                    }
                } catch (\Exception $e) {
                    Log::warning("Skipped a YouTube channel for user {$this->userId} due to error: ".$e->getMessage());
                    $processedCount++; // Still increment to keep total accurate
                }
            }

            Log::info("ProcessYouTubeImport completed for user {$this->userId}. Total: {$totalImported}, New: {$newChannelsAdded}");

            if ($newChannelsAdded > 0) {
                SourcesChanged::dispatch($this->userId);
            }

            // 5. Update Integration Phase
            $integration = \App\Models\Integration::where('user_id', $this->userId)
                ->where('provider', 'youtube')
                ->first();
            if ($integration && $integration->phase === \App\Models\Integration::PHASE_CONNECTING) {
                try {
                    $integration->transitionTo(\App\Models\Integration::PHASE_DONE);
                } catch (\App\Exceptions\InvalidIntegrationTransitionException $e) {
                    Log::warning('Phase transition skipped: '.$e->getMessage());
                }
            }

            // 6. Notify UI
            $message = $newChannelsAdded > 0
                ? "{$newChannelsAdded} new channels added"
                : 'YouTube synced successfully';

            $description = $newChannelsAdded > 0
                ? 'Your new YouTube subscriptions have been added to your sources.'
                : "All {$totalImported} of your subscriptions are already in your sources.";

            app(\App\Services\NotificationService::class)->notify(
                userId: $this->userId,
                type: 'integration.youtube.import.completed',
                message: $message,
                meta: ['description' => $description],
                dedupKey: 'youtube_import_completed_'.$this->userId,
                displayMode: 'notice',
                isDismissible: true
            );

            event(new YouTubeImportCompleted($this->userId, $totalImported, $totalActive));

        } catch (\Exception $e) {
            Log::error("ProcessYouTubeImport failed for user {$this->userId}: ".$e->getMessage(), [
                'trace' => $e->getTraceAsString(),
            ]);

            $integration = \App\Models\Integration::where('user_id', $this->userId)
                ->where('provider', 'youtube')
                ->first();
            if ($integration) {
                try {
                    $integration->transitionTo(\App\Models\Integration::PHASE_FAILED, 'Import failed. Please try again.');
                } catch (\App\Exceptions\InvalidIntegrationTransitionException $e) {
                    Log::warning('Phase transition skipped: '.$e->getMessage());
                }
            }

            app(\App\Services\NotificationService::class)->notify(
                userId: $this->userId,
                type: 'integration.youtube.import.failed',
                message: 'YouTube Import Failed',
                meta: ['description' => 'We could not import your YouTube subscriptions. Please try again.'],
                dedupKey: 'youtube_import_failed_'.$this->userId,
                displayMode: 'alert',
                isDismissible: true
            );

            // Re-throw so Laravel's retry mechanism handles it
            $this->fail($e);
        }
    }

    public function failed(\Throwable $exception): void
    {
        Log::error("❌ ProcessYouTubeImport permanently failed for user {$this->userId}", [
            'error' => $exception->getMessage(),
        ]);
        $integration = \App\Models\Integration::where('user_id', $this->userId)
            ->where('provider', 'youtube')
            ->first();
        if ($integration) {
            try {
                $integration->transitionTo(\App\Models\Integration::PHASE_FAILED, 'YouTube import permanently failed.');
            } catch (\App\Exceptions\InvalidIntegrationTransitionException $e) {
                Log::warning('Phase transition skipped: '.$e->getMessage());
            }
        }

        event(new \App\Events\YouTubeImportCompleted($this->userId, 0, 0)); // Unblock UI
    }
}
