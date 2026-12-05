<?php

namespace App\Domain\Updates;

use Carbon\Carbon;
use Illuminate\Support\Collection;

class BurstGrouper
{
    /**
     * Groups updates from the same source within a 6h window into bursts.
     */
    public function group(array $groups): array
    {
        $result = [];

        foreach ($groups as $key => $collection) {
            $result[$key] = $this->process($collection);
        }

        return $result;
    }

    public function process(Collection $collection, string $sortBy = 'sent_at'): Collection
    {
        if ($collection->isEmpty()) {
            return $collection;
        }

        return $this->groupBySourceBurst($collection, $sortBy);
    }

    protected function groupBySourceBurst(Collection $updates, string $sortBy = 'sent_at'): Collection
    {
        $resultItems = [];

        // 🧠 Safety Guard: Flatten any incoming bursts or invalid data points before re-grouping.
        // This ensures the grouper always works on a flat list of individual updates.
        $updates = $updates->flatMap(function ($u) {
            if (empty($u)) {
                return [];
            }

            return (data_get($u, 'type') === 'burst')
                ? (data_get($u, 'items') ?? [])
                : [$u];
        })->filter(fn ($u) => ! empty(data_get($u, 'id')));

        // 1. Group by Source ID AND stable 6-hour Time Buckets
        $bySource = $updates->groupBy(function ($u) use ($sortBy) {
            $sourceId = data_get($u, 'source.id') ?? data_get($u, 'source_id') ?? 0;
            $ts = data_get($u, $sortBy) ?? data_get($u, 'sent_at') ?? data_get($u, 'created_at');

            // Create a stable bucket ID based on Y-m-d and 6-hour block (0, 6, 12, 18)
            $date = $ts ? \Carbon\Carbon::parse($ts) : now();
            $bucket = floor($date->hour / 6) * 6;
            $bucketId = $date->format('Ymd').'H'.$bucket;

            return "{$sourceId}-b{$bucketId}";
        });

        foreach ($bySource as $sourceId => $sourceUpdates) {
            if ($sourceId == 0) {
                foreach ($sourceUpdates as $u) {
                    $resultItems[] = $u;
                }

                continue;
            }

            // 2. Sort source updates by time (DESC)
            $sorted = $sourceUpdates->sortByDesc(fn ($u) => data_get($u, $sortBy) ?? data_get($u, 'sent_at') ?? data_get($u, 'created_at'));
            $chunk = [];
            $lastTime = null;

            foreach ($sorted as $update) {
                $timeValue = data_get($update, $sortBy) ?? data_get($update, 'sent_at') ?? data_get($update, 'created_at');
                $currentTime = $timeValue instanceof Carbon
                    ? $timeValue
                    : ($timeValue ? Carbon::parse($timeValue) : now());

                if ($lastTime && $currentTime->diffInHours($lastTime, true) > 6) {
                    // Process chunk
                    $processed = $this->processBurstChunk($chunk, $sortBy);
                    foreach ($processed as $p) {
                        $resultItems[] = $p;
                    }
                    $chunk = [];
                }

                $chunk[] = $update;
                $lastTime = $currentTime;
            }

            if (! empty($chunk)) {
                $processed = $this->processBurstChunk($chunk, $sortBy);
                foreach ($processed as $p) {
                    $resultItems[] = $p;
                }
            }
        }

        return collect($resultItems)->sortByDesc(function ($u) use ($sortBy) {
            $ts = (data_get($u, 'type') === 'burst')
                ? (data_get($u, 'latest_timestamp'))
                : (data_get($u, $sortBy) ?? data_get($u, 'sent_at'));

            return $ts ? \Illuminate\Support\Carbon::parse($ts) : now();
        })->values();
    }

    private function processBurstChunk(array $chunk, string $sortBy = 'sent_at'): array
    {
        if (count($chunk) < 2) {
            return $chunk;
        }

        $sortedItems = collect($chunk)->sortByDesc(fn ($u) => data_get($u, 'intelligence_score', 0))->values();
        $representative = $sortedItems->first();

        $unreadCount = $sortedItems->filter(fn ($u) => empty(data_get($u, 'read_at')))->count();
        $totalCount = $sortedItems->count();

        $sourceId = data_get($representative, 'source.id') ?? data_get($representative, 'source_id') ?? 0;
        $repId = data_get($representative, 'id');

        $ts = data_get($representative, $sortBy) ?? data_get($representative, 'sent_at') ?? now();
        $tsHash = is_string($ts) ? substr(md5($ts), 0, 6) : $ts->timestamp;

        return [[
            'type' => 'burst',
            'id' => "burst-{$sourceId}-{$repId}-c{$totalCount}-{$tsHash}",
            'source' => data_get($representative, 'source'),
            'count' => $totalCount,
            'unread_count' => $unreadCount,
            'items' => $sortedItems->toArray(), // TRANSFORM TO PLAIN ARRAYS
            'latest_timestamp' => data_get($representative, $sortBy) ?? data_get($representative, 'sent_at') ?? data_get($representative, 'created_at'),
            'intelligence_score' => data_get($representative, 'intelligence_score', 0),
            // Group gets an entrance animation if any item arrived via loadMore or live append.
            'is_new' => $sortedItems->contains(fn ($u) => (bool) data_get($u, 'is_new', false)),
        ]];
    }
}
