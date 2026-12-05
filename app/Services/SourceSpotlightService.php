<?php

namespace App\Services;

use App\Cache\SourceSpotlightCache;
use App\Models\Source;
use App\Services\Resolvers\SourceBadgeResolver;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

class SourceSpotlightService
{
    public function __construct(
        private SourceInsightsService $insightsService,
        private SourceBadgeResolver $badgeResolver
    ) {}

    /**
     * Get 12 curated spotlight sources with diversity and deduplication rules.
     * Returns an array with 'sources' and 'overflowCount'.
     */
    public function getForUser(int $userId, int $limit = 12): array
    {
        $hourSeed = now()->format('YmdH');
        $suffix = "limit:{$limit}:{$hourSeed}";

        return SourceSpotlightCache::remember(
            $userId,
            fn () => $this->curatedSelection($userId, $limit, $hourSeed),
            $suffix
        );
    }

    /**
     * The Score-Driven Ranking Pipeline: Filter -> Score -> Rank -> Select.
     */
    protected function curatedSelection(int $userId, int $limit, string $hourSeed): array
    {
        // 1. Get Pool of Potential Matches (Active with updates)
        $pool = $this->getHighSignalSources($userId, 40);

        // 2. Attach Insights & Scores
        $pool = $this->attachInsightsAndBadges($userId, $pool, false);

        // 3. Filter: ACTIONABLE ONLY (Must have unread content)
        // [v3.1 Rule]: Items with Spiking/New badge (or score > 0.8) require unread >= 1. Others require unread >= 2.
        $rankedPool = $pool->filter(function ($s) {
            $insight = $s->insights;
            if (! $insight || $insight->unread_updates_count < 1) {
                return false;
            }

            $score = $insight->spotlight_score ?? 0;
            $badge = $s->badge_info['label'] ?? '';

            $isTopSignal = $score > 0.8 || in_array($badge, ['Spiking', 'New']);
            $minUnread = $isTopSignal ? 1 : 2;

            return $insight->unread_updates_count >= $minUnread && $score > 0.1;
        })->sortByDesc(fn ($s) => $s->insights->spotlight_score ?? 0)->values();

        // 4. Select Top Signals (Up to limit)
        $finalSelection = $rankedPool->take($limit);

        // 5. Backfill (If less than $limit cards to ensure a decent slider)
        $minCards = $limit;
        if ($finalSelection->count() < $minCards) {
            $needed = $minCards - $finalSelection->count();
            $excludeIds = $finalSelection->pluck('id')->toArray();

            // Search for high-quality soft signals (Hidden Gems, New, or high engagement)
            $backfill = $this->getSoftSignalSources($userId, $needed, $excludeIds);
            $backfill = $this->attachInsightsAndBadges($userId, $backfill, true);

            $finalSelection = $finalSelection->merge($backfill);
        }

        // 6. Domain Dedup & Final Ranking by Signal Strength (Score)
        $finalSelection = $finalSelection->unique(function ($s) {
            return $s->primary_domain ?? $s->domain ?? $s->id;
        })->sortByDesc(fn ($s) => $s->insights->spotlight_score ?? 0)
            ->values()
            ->take($limit);

        return [
            'sources' => $finalSelection,
            'overflowCount' => 0, // Overflow is no longer used in slider UX
        ];
    }

    /**
     * Layer 1: SEARCH FOR SIGNALS
     */
    protected function getHighSignalSources(int $userId, int $limit): Collection
    {
        // Recently active sources are the best candidates for high signal
        return Source::query()
            ->forUser($userId)
            ->whereHas('userSettings', fn ($q) => $q->where('user_id', $userId)->where('status', '!=', 'disabled'))
            ->withEngagementCounts($userId)
            ->with(['userSettings' => fn ($q) => $q->where('user_id', $userId)])
            ->orderByLastEmailSent($userId)
            ->limit($limit)
            ->get();
    }

    /**
     * Layer 2: SOFT SIGNAL (High Engagement)
     */
    protected function getSoftSignalSources(int $userId, int $limit, array $excludeIds): Collection
    {
        $backfillPool = collect();

        // Sub-tier A: High Engagement Overall
        $engagementSources = Source::query()
            ->whereHas('userSettings', fn ($q) => $q->where('user_id', $userId)->where('status', '!=', 'disabled'))
            ->whereNotIn('id', $excludeIds)
            ->withEngagementCounts($userId)
            ->withLastEmailSent($userId)
            ->with(['userSettings' => fn ($q) => $q->where('user_id', $userId)])
            ->get();

        $engagementInsights = $this->insightsService->getInsightsForSources($userId, $engagementSources)->keyBy('source_id');

        $engagementSources = $engagementSources->sortByDesc(function ($source) use ($engagementInsights) {
            return $engagementInsights->get($source->id)?->engagement_rate ?? 0.0;
        })->take($limit);

        return $engagementSources->map(function ($s) {
            $s->is_backfill = true;

            return $s;
        });
    }

    private function attachInsightsAndBadges(int $userId, Collection $sources, bool $isBackfill): Collection
    {
        if ($sources->isEmpty()) {
            return collect();
        }

        $insightsMap = $this->insightsService->getInsightsForSources($userId, $sources)->keyBy('source_id');

        return $sources->map(function ($source) use ($insightsMap, $isBackfill) {
            $insight = $insightsMap->get($source->id);
            $source->insights = $insight;
            $source->is_backfill = $isBackfill;

            // Resolve badge early
            $source->badge_info = $this->badgeResolver->resolve($source, $insight, null, $isBackfill);

            return $source;
        });
    }

    /**
     * Invalidate the user's spotlight cache (call after bulk reads like markAllAsRead).
     */
    public static function clearUserCache(int $userId): void
    {
        SourceSpotlightCache::invalidate($userId);
    }
}
