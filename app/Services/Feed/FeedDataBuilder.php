<?php

namespace App\Services\Feed;

use App\Cache\PulseDatasetCache;
use App\Models\User;
use App\Services\Pulse\DTO\PulseDataset;
use App\Services\Pulse\EmailMetricsAggregator;
use App\Services\Pulse\PulseEventRepository;
use App\Services\Pulse\SourceLoader;
use Illuminate\Support\Facades\Cache;

class FeedDataBuilder
{
    public function __construct(
        protected EmailMetricsAggregator $aggregator,
        protected SourceLoader $sourceLoader,
        protected PulseEventRepository $pulseEventRepository
    ) {}

    /**
     * Build the entire dataset for the feed with layered caching and stampede protection.
     * TTL: 60 seconds.
     */
    public function build(User $user): PulseDataset
    {
        return PulseDatasetCache::remember($user->id, function () use ($user) {
            // 🛡️ Cache Stampede Protection: Use Atomic Lock to prevent multiple concurrent DB hits for the same user.
            return Cache::lock("lock:pulse_dataset:{$user->id}", 10)->block(2, function () use ($user) {
                return $this->fresh($user);
            });
        });
    }

    /**
     * Fetch fresh data from the database.
     */
    public function fresh(User $user): PulseDataset
    {
        // 1. Aggregate All Email Metrics (The Master Query)
        $metrics = $this->aggregator->aggregate($user);

        // 2. Load Source Metadata (Optimized Eager Loading)
        $sourceIds = $metrics['sources']->pluck('sourceId');
        $sourcesMeta = $this->sourceLoader->load($user, $sourceIds);

        // 3. Batch Load and Index Pulse Events
        $pulseEvents = $this->pulseEventRepository->load($user);

        return new PulseDataset(
            sources: $metrics['sources'],
            global: $metrics['global'],
            pulseEvents: $pulseEvents,
            sourcesMeta: $sourcesMeta
        );
    }
}
