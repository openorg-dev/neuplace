<?php

namespace App\Jobs;

use App\Events\Cache\SourcesChanged;
use App\Models\Source;
use App\Models\UserSourceSetting;
use App\Services\NotificationService;
use App\Services\RssExtractionService;
use App\Services\Tagging\SourceClassificationDispatcher;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

class FetchFeedMetadataJob implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /**
     * The number of times the job may be attempted.
     */
    public $tries = 3;

    /**
     * The number of seconds the job can run before timing out.
     */
    public $timeout = 30;

    /**
     * Create a new job instance.
     */
    public function __construct(
        public Source $source
    ) {}

    /**
     * The unique ID of the job.
     */
    public function uniqueId(): string
    {
        return (string) $this->source->id;
    }

    /**
     * Execute the job.
     */
    public function handle(RssExtractionService $rssService, NotificationService $notificationService): void
    {
        $source = $this->source;
        // Identify users subscribed to this source to notify them
        $subscriberIds = UserSourceSetting::where('source_id', $source->id)->pluck('user_id');

        try {
            $metadata = $rssService->getMetadata($source);

            $title = $metadata['title'];
            $siteUrl = $metadata['site_url'];
            $description = $metadata['description'] ?? null;

            // 1. Domain Extraction Priority
            // a. Site URL from feed
            // b. Feed URL
            // c. Current primary_domain (fallback)
            $urlForDomain = $siteUrl ?: $source->feed_url;
            $domain = parse_url($urlForDomain, PHP_URL_HOST);

            if ($domain) {
                // Clean subdomain (feeds.example.com -> example.com)
                if (preg_match('/(?P<domain>[a-z0-9\-]+\.[a-z]{2,})$/i', $domain, $matches)) {
                    $domain = $matches['domain'];
                }
            }

            // 2. Metadata Overwrite Policy
            // Only update if current name is generic or missing
            $updates = [
                'status_meta' => Source::STATUS_SUCCESS,
                'last_processed_meta_at' => now(),
            ];

            if ($source->needsMetadataEnrichment()) {
                $finalTitle = $title;

                // Final generic check on the fetched title
                $cleanTitle = strtolower(trim($title));
                if (empty($cleanTitle) || in_array($cleanTitle, Source::GENERIC_NAMES) || strlen($cleanTitle) < 3) {
                    $finalTitle = $domain ?: $source->source_name;
                }

                $updates['source_name'] = $finalTitle;
                // Slug is NOT updated to preserve route stability as per plan
            }

            if ($domain && empty($source->primary_domain)) {
                $updates['primary_domain'] = $domain;
            }

            // Only fill in an empty description; never overwrite an existing one.
            if (filled($description) && blank($source->description)) {
                $updates['description'] = $description;
            }

            $source->update($updates);

            // 3. Sync User-Specific Settings (Gmail-style normalization)
            $changedUserIds = [];
            UserSourceSetting::where('source_id', $source->id)->each(function ($setting) use ($source, $domain, &$changedUserIds) {
                $setting->update([
                    'custom_name' => $setting->custom_name ?: $source->source_name,
                    'custom_domain' => $setting->custom_domain ?: ($domain ?: $source->primary_domain),
                    'updated_at' => now(),
                ]);

                if ($setting->wasChanged()) {
                    $changedUserIds[] = $setting->user_id;
                }
            });

            foreach (array_unique($changedUserIds) as $changedUserId) {
                SourcesChanged::dispatch((int) $changedUserId);
            }

            // Dispatch classification after saving description so the classifier has it;
            // queued on behalf of an opted-in subscriber.
            SourceClassificationDispatcher::dispatchForAnySubscriber($source);

            // Notify users of success (Updates the processing toast)
            foreach ($subscriberIds as $userId) {
                $notificationService->notify(
                    userId: $userId,
                    type: 'source.add.completed',
                    message: 'RSS Metadata enriched successfully',
                    meta: [
                        'name' => $source->source_name,
                        'source_id' => $source->id,
                    ],
                    dedupKey: "source.add.{$source->id}",
                    displayMode: 'toast'
                );
            }

            Log::info('[RSS Metadata Enrichment Success]', [
                'source_id' => $source->id,
                'new_name' => $source->source_name,
                'domain' => $domain,
            ]);

        } catch (\Throwable $e) {
            $source->update([
                'status_meta' => Source::STATUS_FAILED,
                'last_processed_meta_at' => now(),
            ]);

            // Notify users of failure (Provides a persistent Alert)
            foreach ($subscriberIds as $userId) {
                $notificationService->notify(
                    userId: $userId,
                    type: 'source.add.failed',
                    message: "Failed to fetch metadata for {$source->feed_url}",
                    meta: [
                        'url' => $source->feed_url,
                        'source_id' => $source->id,
                        'message' => $e->getMessage(),
                    ],
                    dedupKey: "source.add.{$source->id}",
                    displayMode: 'toast'
                );
            }

            Log::error('[RSS Metadata Enrichment Failed]', [
                'source_id' => $source->id,
                'error' => $e->getMessage(),
            ]);

            throw $e;
        }
    }
}
