<?php

namespace App\Traits\Updates;

use App\Models\ExtractedEmail;
use App\Models\Source;
use App\Services\Pulse\EmailMetricsAggregator;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

trait ResolvesSourceMetrics
{
    /** @var array|null Cached metrics result for the current request context */
    protected ?array $requestMetricsCache = null;

    public function dehydrateResolvesSourceMetrics(): void
    {
        $this->requestMetricsCache = null;
    }

    /**
     * Resolve comprehensive source metrics including total unread count.
     */
    public function resolveSourceMetrics(int $sourceId, bool $fastMode = false): array
    {
        $userId = Auth::id();

        // 1. Fetch total + unread counts (indexed queries: user_id + source_id)
        $baseQuery = ExtractedEmail::where('user_id', $userId)
            ->where('source_id', $sourceId)
            ->whereNull('deleted_at');

        $totalCount = (clone $baseQuery)->count();
        $totalUnreadCount = (clone $baseQuery)->whereNull('read_at')->count();

        // If in fast mode, we skip heavy calculations (rates, volume)
        // This is used for navigation where speed is priority over full engagement metrics.
        if ($fastMode) {
            return [
                'read_rate' => 0,
                'engagement_rate' => 0,
                'monthly_volume' => 0,
                'today_count' => 0,
                'unread_count' => $totalUnreadCount,
                'total_count' => $totalCount,
            ];
        }

        // 2. Fetch/Cache heavy aggregated metrics (Engagement, Volume)
        if ($this->requestMetricsCache === null) {
            $aggregator = app(EmailMetricsAggregator::class);
            $this->requestMetricsCache = $aggregator->aggregate(Auth::user());
        }

        $metrics = $this->requestMetricsCache;
        $sourceMetrics = $metrics['sources']?->firstWhere('sourceId', $sourceId);

        if (! $sourceMetrics) {
            return [
                'read_rate' => 0,
                'engagement_rate' => 0,
                'monthly_volume' => 0,
                'today_count' => 0,
                'unread_count' => $totalUnreadCount,
                'total_count' => $totalCount,
            ];
        }

        $readRate = $sourceMetrics->totalCount > 0 ? (int) (($sourceMetrics->readCount / $sourceMetrics->totalCount) * 100) : 0;
        $engRate = $sourceMetrics->totalCount > 0 ? (int) (($sourceMetrics->engagedCount / $sourceMetrics->totalCount) * 100) : 0;

        return [
            'read_rate' => $readRate,
            'engagement_rate' => $engRate,
            'monthly_volume' => $sourceMetrics->totalCount,
            'today_count' => $sourceMetrics->todayCount,
            'unread_count' => $totalUnreadCount,
            'total_count' => $totalCount,
        ];
    }

    /**
     * Resolve metrics for multiple sources at once to prevent N+1 queries.
     *
     * @return array Mapping of sourceId => metricsArray
     */
    public function bulkResolveSourceMetrics(array $sourceIds, bool $fastMode = false): array
    {
        if (empty($sourceIds)) {
            return [];
        }

        $userId = Auth::id();

        // 1. Fetch total + unread counts for all sources in bulk
        $baseQuery = ExtractedEmail::where('user_id', $userId)
            ->whereIn('source_id', $sourceIds)
            ->whereNull('deleted_at');

        $totalCounts = (clone $baseQuery)
            ->select('source_id', DB::raw('count(*) as aggregate'))
            ->groupBy('source_id')
            ->pluck('aggregate', 'source_id');

        $unreadCounts = (clone $baseQuery)
            ->whereNull('read_at')
            ->select('source_id', DB::raw('count(*) as aggregate'))
            ->groupBy('source_id')
            ->pluck('aggregate', 'source_id');

        // 2. Fetch/Cache heavy aggregated metrics if not in fast mode
        if (! $fastMode && $this->requestMetricsCache === null) {
            $aggregator = app(EmailMetricsAggregator::class);
            $this->requestMetricsCache = $aggregator->aggregate(Auth::user());
        }

        $results = [];
        $metrics = $this->requestMetricsCache;

        foreach ($sourceIds as $id) {
            $totalUnreadCount = (int) ($unreadCounts[$id] ?? 0);
            $totalEmailCount = (int) ($totalCounts[$id] ?? 0);

            if ($fastMode || ! $metrics) {
                $results[$id] = [
                    'read_rate' => 0,
                    'engagement_rate' => 0,
                    'monthly_volume' => 0,
                    'today_count' => 0,
                    'unread_count' => $totalUnreadCount,
                    'total_count' => $totalEmailCount,
                ];

                continue;
            }

            $sourceMetrics = $metrics['sources']?->firstWhere('sourceId', $id);

            if (! $sourceMetrics) {
                $results[$id] = [
                    'read_rate' => 0,
                    'engagement_rate' => 0,
                    'monthly_volume' => 0,
                    'today_count' => 0,
                    'unread_count' => $totalUnreadCount,
                    'total_count' => $totalEmailCount,
                ];

                continue;
            }

            $readRate = $sourceMetrics->totalCount > 0 ? (int) (($sourceMetrics->readCount / $sourceMetrics->totalCount) * 100) : 0;
            $engRate = $sourceMetrics->totalCount > 0 ? (int) (($sourceMetrics->engagedCount / $sourceMetrics->totalCount) * 100) : 0;

            $results[$id] = [
                'read_rate' => $readRate,
                'engagement_rate' => $engRate,
                'monthly_volume' => $sourceMetrics->totalCount,
                'today_count' => $sourceMetrics->todayCount,
                'unread_count' => $totalUnreadCount,
                'total_count' => $totalEmailCount,
            ];
        }

        return $results;
    }
}
