<?php

namespace App\Services\Pulse;

use App\Models\User;
use App\Services\Pulse\DTO\GlobalMetrics;
use App\Services\Pulse\DTO\SourceMetrics;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class EmailMetricsAggregator
{
    /**
     * Aggregate all necessary metrics for a user in a single request.
     * Optimized for 30-day activity window to prevent 'Dataset Size Explosion'.
     *
     * @return array{sources: Collection<SourceMetrics>, global: GlobalMetrics}
     */
    public function aggregate(User $user): array
    {
        return self::memoizedAggregate($user->id);
    }

    /**
     * @return array{sources: Collection<SourceMetrics>, global: GlobalMetrics}
     */
    private static function memoizedAggregate(int $userId): array
    {
        return once(function () use ($userId) {
            $activityWindow = now()->subDays(30);

            $today = today()->toDateString();
            $sub1Day = now()->subDay()->toDateTimeString();
            $sub7Days = now()->subDays(7)->toDateTimeString();
            $sub48Hours = now()->subHours(48)->toDateTimeString();
            $sub2Days = now()->subDays(2)->toDateTimeString();

            // 1. Source-based Aggregation (The Master Query)
            $sourceResults = DB::table('extracted_emails as e')
                ->leftJoin('reminders as r', function ($join) {
                    $join->on('e.id', '=', 'r.email_id')
                        ->where(function ($q) {
                            $q->whereNull('r.remind_until')
                                ->orWhere('r.remind_until', '>=', now());
                        });
                })
                ->where('e.user_id', $userId)
                ->where('e.sent_at', '>=', $activityWindow)
                ->whereNull('e.deleted_at')
                ->whereExists(function ($query) use ($userId) {
                    $query->select(DB::raw(1))
                        ->from('user_source_settings')
                        ->whereColumn('user_source_settings.source_id', 'e.source_id')
                        ->where('user_source_settings.user_id', $userId)
                        ->where('user_source_settings.status', '!=', 'disabled')
                        ->whereNull('user_source_settings.deleted_at');
                })
                ->select([
                    'e.source_id',
                    DB::raw('COUNT(*) as total_count'),
                    DB::raw('SUM(e.read_at IS NOT NULL) as read_count'),
                    DB::raw('SUM(e.read_at IS NULL) as unread_count'),
                    DB::raw('SUM(e.engaged_at IS NOT NULL) as engaged_count'),
                    DB::raw('MAX(e.sent_at) as last_sent'),
                    DB::raw('MIN(e.sent_at) as first_seen'),
                    DB::raw("MAX(CASE WHEN e.sent_at < '{$today}' THEN e.sent_at END) as last_before_today"),
                    DB::raw("COUNT(CASE WHEN e.sent_at >= '{$today}' THEN 1 END) as today_count"),
                    DB::raw("COUNT(CASE WHEN e.sent_at >= '{$sub1Day}' THEN 1 END) as last_24h_count"),
                    DB::raw("SUM(CASE 
            WHEN e.saved_at >= '{$sub7Days}' THEN 3 
            WHEN e.engaged_at >= '{$sub7Days}' THEN 2 
            WHEN e.read_at >= '{$sub7Days}' THEN 1 
            ELSE 0 END) as engagement_score_7d"),
                    DB::raw("COUNT(CASE 
            WHEN e.read_at IS NULL AND e.base_score >= 80 AND e.sent_at >= '{$sub48Hours}' 
            THEN 1 END) as unread_high_value_count"),
                    DB::raw('COUNT(r.id) as reminder_count'),
                ])
                ->groupBy('e.source_id')
                ->get();

            $sources = $sourceResults->map(fn ($row) => SourceMetrics::fromArray((array) $row));

            // 2. Global Metrics (Derived from SourceMetrics + One simple query for total/saved/reminders)
            // We derive active/unread/today from the sources, but we need saved_count and total across ALL time (optionally).
            $globalResult = DB::table('extracted_emails as e')
                ->leftJoin('reminders as r', function ($join) {
                    $join->on('e.id', '=', 'r.email_id')
                        ->where(function ($q) {
                            $q->whereNull('r.remind_until')
                                ->orWhere('r.remind_until', '>=', now());
                        });
                })
                ->where('e.user_id', $userId)
                ->whereNull('e.deleted_at')
                ->whereExists(function ($query) use ($userId) {
                    $query->select(DB::raw(1))
                        ->from('user_source_settings')
                        ->whereColumn('user_source_settings.source_id', 'e.source_id')
                        ->where('user_source_settings.user_id', $userId)
                        ->where('user_source_settings.status', '!=', 'disabled')
                        ->whereNull('user_source_settings.deleted_at');
                })
                ->select([
                    DB::raw('COUNT(*) as total'),
                    DB::raw('SUM(e.read_at IS NULL) as unread'),
                    DB::raw('SUM(e.saved_at IS NOT NULL) as saved'),
                    DB::raw("COUNT(CASE WHEN e.saved_at IS NOT NULL AND e.read_at IS NULL AND e.saved_at <= '{$sub2Days}' THEN 1 END) as forgotten_saved"),
                    DB::raw("COUNT(CASE WHEN e.sent_at >= '{$today}' THEN 1 END) as today"),
                    DB::raw('COUNT(r.id) as active_reminders'),
                    DB::raw("SUM(CASE 
            WHEN e.saved_at >= '{$sub7Days}' OR e.engaged_at >= '{$sub7Days}' OR e.read_at >= '{$sub7Days}' 
            THEN 1 ELSE 0 END) as global_engaged_7d"),
                ])
                ->first();

            $globalData = (array) $globalResult;

            $youtubeData = Cache::get("user_{$userId}_youtube_discoveries_v1");
            if ($youtubeData) {
                $globalData['youtube_pending_count'] = $youtubeData['count'] ?? 0;
                $globalData['youtube_discovered_names'] = $youtubeData['names'] ?? [];
                $globalData['youtube_remaining_count'] = $youtubeData['remaining'] ?? 0;
            }

            $global = GlobalMetrics::fromArray($globalData);

            return [
                'sources' => $sources,
                'global' => $global,
            ];
        });
    }
}
