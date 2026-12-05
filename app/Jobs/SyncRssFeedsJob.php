<?php

namespace App\Jobs;

use App\Events\Cache\SourcesChanged;
use App\Events\Cache\UpdatesIngested;
use App\Exceptions\ExternalServiceException;
use App\Models\Source;
use App\Services\CircuitBreakerService;
use App\Services\RssExtractionService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

class SyncRssFeedsJob implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /**
     * Number of times the job may be attempted.
     * High $tries accommodates RssThrottleMiddleware release(5) attempts while $maxExceptions
     * caps real failures. retryUntil is avoided because it counts queue wait time.
     */
    public int $tries = 10;

    /**
     * Maximum number of unhandled exceptions to allow before failing.
     */
    public int $maxExceptions = 3;

    /**
     * The number of seconds the job can run before timing out.
     */
    public int $timeout = 45;

    /**
     * Calculate the number of seconds to wait before retrying the job.
     *
     * @return array<int, int>
     */
    public function backoff(): array
    {
        return [30, 60, 120];
    }

    /**
     * The unique ID of the job.
     */
    public function uniqueId(): string
    {
        return 'rss_sync_source_'.($this->source?->id ?? 'null');
    }

    /**
     * The number of seconds the job is unique for.
     */
    public function uniqueFor(): int
    {
        return 1800; // 30 minutes
    }

    /**
     * Get the middleware the job should pass through.
     *
     * @return array<int, object>
     */
    public function middleware(): array
    {
        return [new \App\Jobs\Middleware\RssThrottleMiddleware];
    }

    /**
     * Create a new job instance.
     */
    public function __construct(
        public ?Source $source = null
    ) {
        $this->onQueue(config('integrations.rss.sync.queue', 'rss-sync'));
    }

    /**
     * Execute the job.
     */
    public function handle(RssExtractionService $rssService): void
    {
        if (! $this->source) {
            Log::warning('SyncRssFeedsJob called without a source.');

            return;
        }

        $source = $this->source;
        $domain = parse_url($source->feed_url, PHP_URL_HOST) ?? 'unknown';
        $breaker = new CircuitBreakerService("rss:{$domain}");

        // 1. Skip if circuit breaker is open
        if ($breaker->isOpen()) {
            Log::info("[CircuitBreaker] '{$domain}' OPEN — skipping this cycle.", [
                'source_id' => $source->id,
            ]);

            // Cannot use release() here because it increments attempts under $tries and would
            // push the job to failed_jobs; the next 30m scheduler dispatch will retry.
            return;
        }

        // 2. Normal processing
        $subscribers = collect();

        try {
            $previousStatusMeta = $source->status_meta;
            if ($source->status_meta !== Source::STATUS_SUCCESS) {
                $source->update(['status_meta' => Source::STATUS_PROCESSING]);
            }

            $userSettings = \App\Models\UserSourceSetting::where('source_id', $source->id)
                ->where('status', '!=', 'disabled')
                ->get(['id', 'user_id', 'created_at', 'status'])
                ->keyBy('user_id');

            $subscribers = $userSettings->keys();

            if (str_contains($source->feed_url, 'youtube.com')) {
                $pausedUsers = \App\Models\Integration::whereIn('user_id', $subscribers)
                    ->where('provider', 'youtube')
                    ->whereIn('phase', [\App\Models\Integration::PHASE_PAUSED, \App\Models\Integration::PHASE_REVOKED])
                    ->pluck('user_id');

                if ($pausedUsers->isNotEmpty()) {
                    $subscribers = $subscribers->diff($pausedUsers);
                }
            }

            if ($subscribers->isEmpty()) {
                // Pause the dead-source clock when no one is listening (e.g. YouTube paused)
                // so a stale 404 does not immediately mark the channel dead upon resume.
                $breaker->recordSourceSuccess($source->id);
                $source->update(['status_meta' => $previousStatusMeta]);

                return;
            }

            $items = $rssService->fetch($source)->take(100);

            if ($items->isEmpty()) {
                $source->update(['status_meta' => Source::STATUS_SUCCESS]);
                $breaker->recordSuccess();
                $breaker->recordSourceSuccess($source->id);

                return;
            }

            $messageIds = $items->pluck('message_id')->toArray();

            $existingCombinations = \App\Models\ExtractedEmail::withTrashed()
                ->whereIn('user_id', $subscribers)
                ->whereIn('message_id', $messageIds)
                ->select(['user_id', 'message_id'])
                ->get()
                ->map(fn ($row) => $row->user_id.':'.$row->message_id)
                ->toArray();

            // "Clean subjects" is per-user; apply when writing each user's row since the feed is fetched once per source.
            $cleanSubjectUserIds = \App\Models\User::whereIn('id', $subscribers)
                ->get(['id', 'preferences'])
                ->filter(fn ($user) => (bool) ($user->preferences['clean_subjects'] ?? false))
                ->pluck('id');

            $bulkData = [];
            $reactivatedUserIds = [];
            $now = now();

            foreach ($items as $itemData) {
                $itemDate = $itemData['sent_at'] ?? null;

                foreach ($subscribers as $userId) {
                    $setting = $userSettings->get($userId);

                    if ($setting && $itemDate && $itemDate->isBefore($setting->created_at)) {
                        continue;
                    }

                    if ($setting && $setting->status === 'inactive') {
                        $setting->update(['status' => 'active']);
                        $setting->status = 'active';
                        $reactivatedUserIds[] = (int) $userId;
                    }

                    $comboKey = $userId.':'.$itemData['message_id'];

                    if (in_array($comboKey, $existingCombinations)) {
                        continue;
                    }

                    $row = $itemData;
                    $row['user_id'] = $userId;
                    if ($cleanSubjectUserIds->contains($userId)) {
                        $row['subject'] = \App\Helpers\SubjectCleaner::clean($row['subject'] ?? null);
                    }
                    $row['public_id'] = \App\Models\ExtractedEmail::generateUniquePublicId();
                    $row['created_at'] = $now;
                    $row['updated_at'] = $now;

                    $bulkData[] = $row;
                }
            }

            if (! empty($bulkData)) {
                foreach (array_chunk($bulkData, 500) as $chunk) {
                    \App\Models\ExtractedEmail::insert($chunk);
                }

                foreach (array_unique(array_column($bulkData, 'user_id')) as $affectedUserId) {
                    UpdatesIngested::dispatch((int) $affectedUserId, [$source->id]);
                }
            }

            foreach (array_unique($reactivatedUserIds) as $reactivatedUserId) {
                SourcesChanged::dispatch($reactivatedUserId);
            }

            $source->update(['status_meta' => Source::STATUS_SUCCESS]);

            // Reset consecutive error and dead-source counters on success
            $breaker->recordSuccess();
            $breaker->recordSourceSuccess($source->id);

            Log::info('[RSS Sync]', [
                'source_id' => $source->id,
                'name' => $source->source_name,
                'subscribers' => $subscribers->count(),
                'imported_rows' => count($bulkData),
                'total_items_in_feed' => $items->count(),
            ]);

        } catch (ExternalServiceException $e) {
            // External service error (HTTP 4xx / 5xx)
            $source->update(['status_meta' => Source::STATUS_FAILED]);

            Log::warning("[RSS] External service error for source {$source->id}", [
                'domain' => $domain,
                'http_status' => $e->httpStatus,
                'consecutive' => $breaker->getConsecutiveFailures() + 1,
            ]);

            $wasOpen = $breaker->isOpen();
            $breaker->recordFailure();
            $nowOpen = $breaker->isOpen();

            // Notify if circuit breaker just opened
            if (! $wasOpen && $nowOpen) {
                $this->handleCircuitOpen($domain, $source->id);
            }

            // 404 is permanent: do not retry or send to failed_jobs
            if ($e->httpStatus === 404) {
                // Only track dead-source duration when the circuit is closed; an open circuit means a domain-wide outage.
                if (! $nowOpen && $breaker->shouldMarkSourceDead($source->id)) {
                    $this->markSourceInactive($source);
                }

                return;
            }

            // 5xx, 408, and 429 are transient: let the next 30m dispatch cycle retry instead of failing.
            if ($e->httpStatus >= 500 || in_array($e->httpStatus, [408, 429], true)) {
                return;
            }

            throw $e;
        } catch (\Exception $e) {
            // Internal error (parse, DB, etc.)
            $source->update(['status_meta' => Source::STATUS_FAILED]);
            Log::error("Failed to sync RSS feed for source {$source->id}: ".$e->getMessage());
            throw $e;
        }
    }

    /**
     * Log when the circuit breaker opens.
     *
     * User and admin notifications are intentionally omitted to avoid noise from
     * transient morning API outages; the circuit breaker still protects and logs.
     */
    private function handleCircuitOpen(string $domain, int $sourceId): void
    {
        $userCount = \App\Models\UserSourceSetting::whereHas(
            'source',
            fn ($q) => $q->whereRaw('feed_url LIKE ?', ["%{$domain}%"])
        )
            ->where('status', '!=', 'disabled')
            ->count();

        Log::warning("[CircuitBreaker] '{$domain}' circuit opened (20 consecutive errors). Affected users: {$userCount}. Source ID: {$sourceId}");
    }

    /**
     * Mark a dead source inactive for its active subscribers.
     *
     * No user notification is sent to avoid false alarms; status is shown via the /sources icon.
     */
    private function markSourceInactive(\App\Models\Source $source): void
    {
        $affectedUserIds = \App\Models\UserSourceSetting::where('source_id', $source->id)
            ->where('status', 'active')
            ->pluck('user_id')
            ->unique()
            ->all();

        if (empty($affectedUserIds)) {
            return;
        }

        $updated = \App\Models\UserSourceSetting::where('source_id', $source->id)
            ->where('status', 'active')
            ->update(['status' => 'inactive']);

        if ($updated === 0) {
            return;
        }

        foreach ($affectedUserIds as $affectedUserId) {
            SourcesChanged::dispatch((int) $affectedUserId);
        }

        Log::info("[CircuitBreaker] Source {$source->id} ({$source->source_name}) marked inactive (dead feed).");
    }

    /**
     * Handle a job failure.
     *
     * Transient external errors (5xx, 408, 429) are caught and returned in handle();
     * only permanent 4xx or internal errors (parse, DB, etc.) reach here.
     */
    public function failed(\Throwable $exception): void
    {
        \Illuminate\Support\Facades\Log::warning("[RSS] Job permanently failed for source {$this->source?->id}", [
            'error' => class_basename($exception).': '.\Illuminate\Support\Str::limit($exception->getMessage(), 200),
        ]);

        // Note: failed_jobs cleanup was removed because Job::fail() invokes failed() before
        // the JobFailed event inserts the row into failed_jobs.
    }
}
