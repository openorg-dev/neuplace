<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class SpikeDetectionService
{
    /**
     * Determines which of the given source IDs are currently experiencing an activity spike.
     * Returns an array of source IDs that are spiking.
     */
    public function getSpikingSourceIds(array $sourceIds): array
    {
        if (empty($sourceIds)) {
            return [];
        }

        // We can cache the spike status of sources for a short time (e.g. 15 mins)
        // to avoid heavy DB queries on every page load.
        $keys = array_map(fn ($id) => "source_spike:{$id}", $sourceIds);
        $cached = Cache::many($keys);

        $missingIds = [];
        $spikingIds = [];

        foreach ($sourceIds as $id) {
            $key = "source_spike:{$id}";
            if (isset($cached[$key])) {
                if ($cached[$key] === true) {
                    $spikingIds[] = $id;
                }
            } else {
                $missingIds[] = $id;
            }
        }

        if (empty($missingIds)) {
            return $spikingIds;
        }

        // Calculate for missing IDs
        $now = now();
        $oneDayAgo = $now->copy()->subDay();
        $sevenDaysAgo = $now->copy()->subDays(7);

        // Get 24h count
        $recentCounts = DB::table('extracted_emails')
            ->whereIn('source_id', $missingIds)
            ->where('sent_at', '>=', $oneDayAgo)
            ->groupBy('source_id')
            ->select('source_id', DB::raw('count(*) as count_24h'))
            ->get()
            ->keyBy('source_id');

        // Get 7-day average (baseline)
        $baselineCounts = DB::table('extracted_emails')
            ->whereIn('source_id', $missingIds)
            ->where('sent_at', '>=', $sevenDaysAgo)
            ->where('sent_at', '<', $oneDayAgo)
            ->groupBy('source_id')
            ->select('source_id', DB::raw('count(*) as total_6d'))
            ->get()
            ->keyBy('source_id');

        $toCache = [];

        foreach ($missingIds as $id) {
            $recent = $recentCounts->get($id)?->count_24h ?? 0;
            $baselineTotal = $baselineCounts->get($id)?->total_6d ?? 0;

            // Average per day over the previous 6 days
            $dailyAvg = max(1, $baselineTotal / 6); // avoid division by zero feeling, though not dividing

            // Definition of Spike:
            // 1. More than 1.5x the average daily volume
            // 2. Minimum 3 items in the last 24h (to avoid spiking from 1 to 2)
            $isSpiking = ($recent >= ($dailyAvg * 1.5)) && ($recent >= 3);

            if ($isSpiking) {
                $spikingIds[] = $id;
            }

            $toCache["source_spike:{$id}"] = $isSpiking;
        }

        // Cache for 10 minutes to balance freshness and performance
        Cache::putMany($toCache, now()->addMinutes(10));

        return $spikingIds;
    }
}
