<?php

namespace App\Domain\Updates;

use App\Models\ExtractedEmail;

class SummaryBuilder
{
    /**
     * Builds summary statistics based on the grouped updates.
     */
    public function build(int $userId, array $groupedUpdates): array
    {
        // 1. Calculate Hot Unread
        $hot = $groupedUpdates['hot'] ?? collect();
        $unreadHot = 0;
        foreach ($hot as $item) {
            if (is_array($item) && ($item['type'] ?? '') === 'burst') {
                $unreadHot += ($item['unread_count'] ?? 0);
            } else {
                if (empty(data_get($item, 'read_at'))) {
                    $unreadHot++;
                }
            }
        }

        // 2. Engagement Yield
        $totalItems = 0;
        $yieldItems = 0;
        foreach ($groupedUpdates as $key => $collection) {
            foreach ($collection as $item) {
                $count = (is_array($item) && ($item['type'] ?? '') === 'burst') ? ($item['count'] ?? 1) : 1;
                $totalItems += $count;
                if (in_array($key, ['hot', 'spiking', 'worth_reading'])) {
                    $yieldItems += $count;
                }
            }
        }

        $yield = $totalItems > 0 ? round(($yieldItems / $totalItems) * 100) : 0;

        // 3. Volume 24h
        $volume24h = ExtractedEmail::where('user_id', $userId)
            ->where('sent_at', '>=', now()->subDay())
            ->count();

        return [
            'hot_count' => $hot->count(),
            'unread_hot' => $unreadHot,
            'spiking_sources_count' => ($groupedUpdates['spiking'] ?? collect())->pluck('source_id')->unique()->count(),
            'engagement_yield' => (int) $yield,
            'volume_24h' => $volume24h,
            'last_checked_at' => now()->timestamp,
        ];
    }

    public function buildEmpty(): array
    {
        return [
            'hot_count' => 0,
            'unread_hot' => 0,
            'spiking_sources_count' => 0,
            'engagement_yield' => 0,
            'volume_24h' => 0,
            'last_checked_at' => now()->timestamp,
        ];
    }
}
