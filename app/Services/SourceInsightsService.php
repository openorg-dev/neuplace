<?php

namespace App\Services;

use App\DTOs\SourceInsightsDTO;
use App\Models\ExtractedEmail;
use App\Models\Source;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class SourceInsightsService
{
    /**
     * Regex pattern to identify transactional emails (welcome, verification, etc.)
     * that should be excluded from activity/trend signals.
     */
    const TRANSACTIONAL_REGEX = '^(welcome|verify|confirm|password|reset|receipt|invoice|order|security|signin|login|auth|account|notification|alert)';

    /**
     * Thresholds for signal generation (Minimal Fix Set)
     */
    const MIN_SPIKE_VOLUME = 3;      // Min content emails in 6h to trigger a spike

    const MIN_TREND_VOLUME = 5;      // Min content emails in 24h to trigger a trend

    const MIN_BASELINE_TOTAL = 5;    // Min content emails in 7d to establish a baseline

    const MAX_MOMENTUM_CAP = 10.0;   // Hard cap on momentum multiplier

    /**
     * Build insights for a collection of sources.
     * Use batch queries to avoid N+1.
     */
    public function getInsightsForSources(int $userId, Collection $sources): Collection
    {
        if ($sources->isEmpty()) {
            return collect();
        }

        $sourceIds = $sources->pluck('id')->toArray();

        $missingLastEmailIds = $sources
            ->filter(fn (Source $s) => ! array_key_exists('last_email_sent', $s->getAttributes()))
            ->pluck('id')
            ->all();

        if (! empty($missingLastEmailIds)) {
            $lastSentBySource = ExtractedEmail::query()
                ->where('user_id', $userId)
                ->whereIn('source_id', $missingLastEmailIds)
                ->groupBy('source_id')
                ->selectRaw('source_id, MAX(sent_at) as last_email_sent')
                ->pluck('last_email_sent', 'source_id');

            foreach ($sources as $source) {
                if (! array_key_exists('last_email_sent', $source->getAttributes())) {
                    $source->setAttribute('last_email_sent', $lastSentBySource->get($source->id));
                }
            }
        }

        // 1. Fetch batch stats (last 14 days for trend + overall engagement)
        $stats = $this->getBatchStats($userId, $sourceIds);

        // 2. Fetch all user sources to calculate relative performance (percentiles)
        $allSourceStats = $this->getAllSourceStatsForUser($userId);

        return $sources->map(function ($source) use ($stats, $allSourceStats) {
            $sourceStat = $stats[$source->id] ?? [
                'total_updates' => 0,
                'unread_updates' => 0,
                'current_period' => 0,
                'previous_period' => 0,
                'engaged_updates' => 0,
                'activity_stats' => [0, 0, 0, 0, 0, 0, 0],
            ];

            return $this->buildDTO($source, $sourceStat, $allSourceStats);
        });
    }

    /**
     * Fetches batch statistics for sources including total updates,
     * time-period counts (last 7 days vs previous 7 days), and daily stats for sparklines.
     */
    protected function getBatchStats(int $userId, array $sourceIds): array
    {
        $sevenDaysAgo = now()->subDays(7);
        $fourteenDaysAgo = now()->subDays(14);

        $stats = DB::table('extracted_emails')
            ->where('user_id', $userId)
            ->whereIn('source_id', $sourceIds)
            ->whereNull('deleted_at')
            // Exclude transactional noise from signal calculations
            ->whereRaw('subject NOT REGEXP ?', [self::TRANSACTIONAL_REGEX])
            ->select('source_id')
            ->selectRaw('COUNT(*) as total_updates')
            ->selectRaw('SUM(CASE WHEN created_at >= ? THEN 1 ELSE 0 END) as current_period', [$sevenDaysAgo])
            ->selectRaw('SUM(CASE WHEN created_at < ? AND created_at >= ? THEN 1 ELSE 0 END) as previous_period', [$sevenDaysAgo, $fourteenDaysAgo])
            ->selectRaw('SUM(CASE WHEN created_at >= ? THEN 1 ELSE 0 END) as last_24h', [now()->subHours(24)])
            ->selectRaw('SUM(CASE WHEN created_at >= ? THEN 1 ELSE 0 END) as last_6h', [now()->subHours(6)])
            ->selectRaw('SUM(CASE WHEN created_at < ? AND created_at >= ? THEN 1 ELSE 0 END) as prev_6h', [now()->subHours(6), now()->subHours(12)])
            ->selectRaw('SUM(CASE WHEN engaged_at IS NOT NULL THEN 1 ELSE 0 END) as engaged_updates')
            ->selectRaw('SUM(CASE WHEN created_at >= ? AND engaged_at IS NOT NULL THEN 1 ELSE 0 END) as recent_engaged_updates', [$sevenDaysAgo])
            ->selectRaw('SUM(CASE WHEN read_at IS NULL THEN 1 ELSE 0 END) as unread_updates')
            ->groupBy('source_id')
            ->get()
            ->keyBy('source_id')
            ->map(fn ($item) => (array) $item)
            ->toArray();

        // Fetch AM/PM stats for sparkline (last 7 days = 14 points)
        $sevenDaysAgo = now()->subDays(7)->startOfDay();
        $periodsRaw = DB::table('extracted_emails')
            ->where('user_id', $userId)
            ->whereIn('source_id', $sourceIds)
            ->where('created_at', '>=', $sevenDaysAgo)
            ->whereNull('deleted_at')
            ->whereRaw('subject NOT REGEXP ?', [self::TRANSACTIONAL_REGEX])
            ->select('source_id')
            ->selectRaw('DATE(created_at) as date, FLOOR(HOUR(created_at) / 12) as period, COUNT(*) as count')
            ->groupBy('source_id', 'date', 'period')
            ->get()
            ->groupBy('source_id');

        $result = [];
        foreach ($sourceIds as $id) {
            $stat = $stats[$id] ?? [
                'source_id' => $id,
                'total_updates' => 0,
                'current_period' => 0,
                'previous_period' => 0,
                'engaged_updates' => 0,
                'unread_updates' => 0,
                'last_24h' => 0,
                'last_6h' => 0,
                'prev_6h' => 0,
                'recent_engaged_updates' => 0,
            ];

            $sourcePeriods = $periodsRaw->get($id, collect());
            $counts = [];

            // Generate 14 points: 7 days ago to now, AM then PM for each day
            for ($i = 6; $i >= 0; $i--) {
                $date = now()->subDays($i)->format('Y-m-d');

                // Period 0 (AM: 00:00 - 11:59)
                $am = $sourcePeriods->first(fn ($p) => $p->date == $date && $p->period == 0);
                $counts[] = $am->count ?? 0;

                // Period 1 (PM: 12:00 - 23:59)
                $pm = $sourcePeriods->first(fn ($p) => $p->date == $date && $p->period == 1);
                $counts[] = $pm->count ?? 0;
            }
            $stat['activity_stats'] = $counts;
            $result[$id] = $stat;
        }

        return $result;
    }

    /**
     * Fetches activity stats for all sources of a user to allow relative performance calculation.
     */
    protected function getAllSourceStatsForUser(int $userId): Collection
    {
        $cacheKey = "users:{$userId}:all_source_stats:v1";

        return Cache::remember($cacheKey, now()->addMinutes(15), function () use ($userId) {
            return DB::table('extracted_emails')
                ->where('user_id', $userId)
                ->whereNull('deleted_at')
                ->whereRaw('subject NOT REGEXP ?', [self::TRANSACTIONAL_REGEX])
                ->select('source_id')
                ->selectRaw('COUNT(*) as count')
                ->selectRaw('SUM(CASE WHEN engaged_at IS NOT NULL THEN 1 ELSE 0 END) as engaged')
                ->selectRaw('SUM(CASE WHEN created_at >= ? THEN 1 ELSE 0 END) as recent_count', [now()->subDays(7)])
                ->groupBy('source_id')
                ->get();
        });
    }

    protected function buildDTO(Source $source, array $stat, Collection $allSourceStats): SourceInsightsDTO
    {
        $total = (int) ($stat['total_updates'] ?? 0);
        $current = (int) ($stat['current_period'] ?? 0);
        $engaged = (int) ($stat['engaged_updates'] ?? 0);
        $unread = (int) ($stat['unread_updates'] ?? 0);

        // Raw metrics
        $engagementRate = $total > 0 ? ($engaged / $total) : 0;
        $momentum = $this->calculateMomentum($stat);
        $normalizedActivity = $this->calculateNormalizedActivity($stat);
        $engagementDelta = $this->calculateEngagementDelta($stat);

        // Maturity & State
        $hasEnoughHistory = $this->calculateMaturity($source, $stat);
        $engagementLabel = $this->calculateLabel($engagementRate, $allSourceStats->map(fn ($s) => (int) $s->count > 0 ? (int) $s->engaged / (int) $s->count : 0));
        $isEmerging = $this->calculateEmerging($source, $stat, $engagementLabel);

        // Ranking Engine (Normalization & Scoring)
        $score = $this->calculateSpotlightScore(
            $source,
            $momentum,
            $normalizedActivity,
            $engagementDelta,
            $unread,
            $allSourceStats
        );

        return new SourceInsightsDTO(
            source_id: (int) $source->id,
            total_updates_count: $total,
            unread_updates_count: $unread,
            new_updates_count: $current,
            engagement_rate: (float) $engagementRate,
            engagement_label: $engagementLabel,
            activity_label: $this->calculateLabel($current, $allSourceStats->pluck('recent_count')),
            momentum_6h: (float) $momentum,
            normalized_activity: (float) $normalizedActivity,
            engagement_delta: (float) $engagementDelta,
            spotlight_score: (float) $score,
            top_signals: $this->getTopSignals($momentum, $normalizedActivity, $engagementDelta, $engagementRate, $unread, $stat),
            is_fresh: (bool) $this->calculateFreshness($source),
            has_enough_history: $hasEnoughHistory,
            is_emerging: $isEmerging,
            activity_stats: $stat['activity_stats'] ?? []
        );
    }

    /**
     * Calculates a balanced score (0.0 - 1.0+) for Source Spotlight ranking.
     */
    private function calculateSpotlightScore(Source $source, float $momentum, float $activity, float $engDelta, int $unread, Collection $pool): float
    {
        // 1. Normalization (Min-Maxish scaling against pool)
        $maxMomentum = max(1.0, $pool->pluck('recent_count')->max() / 4); // Guessing momentum scale
        $maxActivity = max(1.0, $pool->pluck('recent_count')->max());
        $maxEngDelta = max(0.1, $pool->map(fn ($s) => (float) $s->engaged / max(1, (int) $s->count))->max());

        $normMomentum = min(1.0, $momentum / 5); // 5x is extreme spike
        $normActivity = min(1.0, $activity / 3); // 3x is high activity
        $normEngagement = min(1.0, max(0, $engDelta) / 0.5); // 50% shift is massive

        // 2. Freshness Decay (Exponential)
        // Importance drops by half every 24 hours of silence
        $latestAt = $source->last_email_sent;
        $hoursSince = $latestAt ? Carbon::parse($latestAt)->diffInHours(now()) : 168;
        $normFreshness = exp(-$hoursSince / 24);

        // 3. Cold Start Protection (P1)
        // Block trends for sources < 24h UNLESS they show extreme signal (last_6h >= 6)
        $settings = $source->userSettings->first();
        $sourceAgeHours = $settings && $settings->created_at ? $settings->created_at->diffInHours(now()) : 999;
        if ($sourceAgeHours < 24 && $momentum < 6.0) {
            $normMomentum = 0;
            $normActivity = 0;
        }

        // 4. Weighted Sum
        $score = ($normMomentum * 0.4) +
                 ($normActivity * 0.2) +
                 ($normEngagement * 0.3) +
                 ($normFreshness * 0.1);

        // 5. Actionability Boost (Unread content)
        if ($unread > 0) {
            $score += log($unread + 1) * 0.05;
        }

        return round($score, 4);
    }

    /**
     * Generates top 2 most significant signals for UI explainability.
     */
    private function getTopSignals(float $momentum, float $activity, float $engDelta, float $engRate, int $unread, array $stat): array
    {
        $signals = [];

        $last6h = (int) ($stat['last_6h'] ?? 0);
        $last24h = (int) ($stat['last_24h'] ?? 0);
        $total7d = (int) ($stat['current_period'] ?? 0);

        $avg6h = round($total7d / 28, 1);
        $avgDaily = round($total7d / 7, 1);

        // 1. Spiking Signal (Short-term momentum)
        if ($momentum >= 2.0) {
            $label = '↑ '.round($momentum, 1).'x vs avg';

            // Refinement: If baseline is meaningful, add context
            if ($total7d >= self::MIN_BASELINE_TOTAL) {
                $label .= " · {$last6h} updates (usual: {$avg6h})";
            } else {
                // Ghost Spike Guard: If low history, only show absolute
                $label = "{$last6h} updates in 6h";
            }

            $signals[] = [
                'type' => 'spike',
                'label' => $label,
                'value' => $momentum,
                'color' => 'amber',
            ];
        }

        // 2. Trending Signal (Consistent high volume)
        if ($activity >= 1.5) {
            $label = 'High activity';

            if ($total7d >= self::MIN_BASELINE_TOTAL) {
                $label = '↑ '.round($activity, 1)."x · {$last24h} updates (usual: {$avgDaily})";
            } else {
                $label = "{$last24h} updates in 24h";
            }

            $signals[] = [
                'type' => 'trend',
                'label' => $label,
                'value' => $activity,
                'color' => 'rose',
            ];
        }

        if ($engDelta > 0.05 || $engRate > 0.4) {
            $label = $engRate > 0.6 ? 'Top engagement' : 'Strong signal';
            $signals[] = [
                'type' => 'engagement',
                'label' => $label,
                'value' => $engRate,
                'color' => 'teal',
            ];
        }

        return array_slice($signals, 0, 2);
    }

    private function calculateMomentum(array $stat): float
    {
        $last6h = (int) ($stat['last_6h'] ?? 0);
        $prev6h = (int) ($stat['prev_6h'] ?? 0);
        $total7d = (int) ($stat['current_period'] ?? 0);

        // 1. Volume Gate: Min 3 content emails in 6h to even consider a spike
        if ($last6h < self::MIN_SPIKE_VOLUME) {
            return 1.0;
        }

        // 2. Baseline Guard: Min 5 emails in 7d to establish a valid baseline
        // Prevents 0 -> 2 jumps from looking like massive spikes
        if ($total7d < self::MIN_BASELINE_TOTAL) {
            return 1.0;
        }

        // 3. Persistence Check: Spike must be somewhat sustained
        // (Either current window is huge or it's a 2nd window of activity)
        $isPersistent = ($last6h >= 5) || ($prev6h >= 1.5);
        if (! $isPersistent) {
            return 1.0;
        }

        // Baseline = avg updates per 6h window over 7 days (28 windows)
        $baseline = $total7d / 28;

        $rawMomentum = round($last6h / max(0.1, $baseline), 2);

        // 4. Outlier Cap: Cap at 10x to prevent single-source domination
        return min($rawMomentum, self::MAX_MOMENTUM_CAP);
    }

    private function calculateMaturity(Source $source, array $stat): bool
    {
        $settings = $source->userSettings->first();
        if (! $settings || ! $settings->created_at) {
            return false;
        }

        $total = (int) ($stat['total_updates'] ?? 0);
        $isOldEnough = $settings->created_at->isBefore(now()->subDays(3));

        return $isOldEnough && $total >= 5;
    }

    private function calculateEmerging(Source $source, array $stat, string $engagementLabel): bool
    {
        $settings = $source->userSettings->first();
        if (! $settings || ! $settings->created_at) {
            return false;
        }

        // Emerging is the buffer between New (0-48h) and Mature (72h+)
        // and requires high signal (Engagement)
        $ageHours = $settings->created_at->diffInHours(now());

        return ($ageHours > 48 && $ageHours <= 72) && ($engagementLabel === 'High');
    }

    private function calculateNormalizedActivity(array $stat): float
    {
        $last24h = (int) ($stat['last_24h'] ?? 0);
        $total7d = (int) ($stat['current_period'] ?? 0);

        // Volume Gate: 5 emails in 24h
        if ($last24h < self::MIN_TREND_VOLUME) {
            return 0.0;
        }

        // Baseline Guard: 5 emails in 7d
        if ($total7d < self::MIN_BASELINE_TOTAL) {
            return 0.0;
        }

        $avgDaily = $total7d / 7;

        return round($last24h / max(0.1, $avgDaily), 2);
    }

    private function calculateEngagementDelta(array $stat): float
    {
        $recentEngaged = (int) ($stat['recent_engaged_updates'] ?? 0);
        $recentTotal = (int) ($stat['current_period'] ?? 0);
        $recentRate = $recentTotal > 0 ? ($recentEngaged / $recentTotal) : 0;

        $totalEngaged = (int) ($stat['engaged_updates'] ?? 0);
        $totalUpdates = (int) ($stat['total_updates'] ?? 0);
        $baselineRate = $totalUpdates > 0 ? ($totalEngaged / $totalUpdates) : 0;

        return round($recentRate - $baselineRate, 4);
    }

    private function calculateFreshness(Source $source): bool
    {
        $settings = $source->userSettings->first();
        if (! $settings || ! $settings->created_at) {
            return false;
        }

        return $settings->created_at->isAfter(now()->subHours(48));
    }

    protected function calculateLabel(float $value, Collection $allValues): string
    {
        if ($allValues->isEmpty() || $value == 0) {
            return 'Low';
        }

        $sorted = $allValues->filter(fn ($v) => $v > 0)->sort()->values();
        if ($sorted->isEmpty()) {
            return 'Low';
        }

        $position = $sorted->search($value);
        $percentile = ($position + 1) / $sorted->count();

        if ($percentile >= 0.8) {
            return 'High';
        }
        if ($percentile >= 0.4) {
            return 'Medium';
        }

        return 'Low';
    }

    /**
     * Calculates relative performance label (e.g. Top 10%) by comparing
     * the source's total volume against the user's other sources.
     */
    protected function calculateRelativePerformance(int $total, Collection $allTotals): ?string
    {
        if ($allTotals->isEmpty() || $total == 0) {
            return null;
        }

        $sorted = $allTotals->sort()->values();
        $position = $sorted->search($total);
        $percentile = ($position + 1) / $sorted->count();

        if ($percentile >= 0.9) {
            return 'Top 10%';
        }
        if ($percentile >= 0.75) {
            return 'Top 25%';
        }

        $average = $allTotals->average();
        if ($total > $average * 1.5) {
            return 'Above Average';
        }

        return null;
    }

    protected function determineSegment(Source $source, int $current, float $trend): string
    {
        $settings = $source->userSettings->first();
        if ($settings && $settings->status === 'disabled') {
            return 'disabled';
        }

        if ($trend > 30 && $current > 3) {
            return 'trending';
        }

        if ($current >= 5) {
            return 'high_activity';
        }

        return 'low_activity';
    }

    /**
     * Get sources with high activity (at least 5 updates in last 7 days).
     */
    public function getHighActivitySources(int $userId, int $limit = 6): Collection
    {
        $sevenDaysAgo = now()->subDays(7);

        // 1. Find source IDs with >= 5 updates in the last 7 days
        $highActivityIds = DB::table('extracted_emails')
            ->where('user_id', $userId)
            ->where('created_at', '>=', $sevenDaysAgo)
            ->whereNull('deleted_at')
            ->select('source_id')
            ->selectRaw('COUNT(*) as count')
            ->groupBy('source_id')
            ->having('count', '>=', 5)
            ->orderByDesc('count')
            ->limit($limit)
            ->pluck('source_id')
            ->toArray();

        if (empty($highActivityIds)) {
            return collect();
        }

        // 2. Fetch the Source models
        $sources = Source::query()
            ->whereIn('id', $highActivityIds)
            ->forUser($userId)
            ->withEngagementCounts($userId)
            ->withLastEmailSent($userId)
            ->with([
                'userSettings' => fn ($q) => $q->where('user_id', $userId)
                    ->select('id', 'user_id', 'source_id', 'custom_name', 'custom_domain', 'status', 'is_favorite', 'created_at', 'watchlist_type'),
            ])
            ->get();

        // 3. Attach insights and return models
        $insights = $this->getInsightsForSources($userId, $sources);
        $insightsMap = $insights->keyBy('source_id');

        return $sources->map(function ($source) use ($insightsMap) {
            $source->insights = $insightsMap->get($source->id);

            return $source;
        });
    }
}
