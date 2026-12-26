<?php

namespace App\Domain\Updates;

use App\Cache\SpotlightSettingsCache;
use App\Models\PulseEvent;
use App\Models\UserSourceSetting;

class SpotlightEngine
{
    public function getDynamicLimit(int $unreadCount): int
    {
        $thresholds = config('spotlight.limits.thresholds', [
            14 => 0,
            30 => 2,
            50 => 3,
        ]);

        $limit = config('spotlight.limits.default', 4);

        // Find the lowest matching threshold
        foreach ($thresholds as $maxUnread => $outputLimit) {
            if ($unreadCount <= $maxUnread) {
                return $outputLimit;
            }
        }

        return $limit;
    }

    public function getDisabledIds(int $userId): array
    {
        return SpotlightSettingsCache::remember($userId, function () use ($userId) {
            return UserSourceSetting::where('user_id', $userId)
                ->where('status', 'disabled')
                ->pluck('source_id')
                ->toArray();
        }, 'muted');
    }

    public function getWatchlistSourceIds(int $userId): array
    {
        return SpotlightSettingsCache::remember($userId, function () use ($userId) {
            return UserSourceSetting::where('user_id', $userId)
                ->whereNotNull('watchlist_type')
                ->pluck('source_id')
                ->toArray();
        }, 'watchlist');
    }

    public function getPenalizedIds(int $userId): array
    {
        return SpotlightSettingsCache::remember($userId, function () use ($userId) {
            return UserSourceSetting::where('user_id', $userId)
                ->where('intelligence_weight', '<', 1.0)
                ->pluck('source_id')
                ->toArray();
        }, 'penalized');
    }

    public function getExcludedSourceIds(int $userId): array
    {
        $mutedIds = $this->getDisabledIds($userId);
        $alertIds = $this->getWatchlistSourceIds($userId);
        $penalizedIds = $this->getPenalizedIds($userId);

        return array_values(array_unique(array_merge($mutedIds, $alertIds, $penalizedIds)));
    }

    public function getIntelligenceWeights(int $userId): array
    {
        return SpotlightSettingsCache::remember($userId, function () use ($userId) {
            return UserSourceSetting::where('user_id', $userId)
                ->pluck('intelligence_weight', 'source_id')
                ->toArray();
        }, 'weights');
    }

    public function getActivePulseSourceIds(int $userId): array
    {
        return PulseEvent::where('user_id', $userId)
            ->where('status', '!=', 'expired')
            ->whereNull('acted_at')
            ->whereNull('dismissed_at')
            ->whereNotNull('source_id')
            ->pluck('source_id')
            ->toArray();
    }

    public static function clearCache(int $userId): void
    {
        SpotlightSettingsCache::invalidate($userId);
    }

    public function resolveLabel($item, int $userAgeDays = 365): ?string
    {
        $score = $item->label_score;

        $earlyUserDays = config('spotlight.scoring.thresholds.early_user_days', 30);
        $isEarlyUser = $userAgeDays < $earlyUserDays;

        $importantThreshold = $isEarlyUser
            ? config('spotlight.scoring.thresholds.important_early', 55)
            : config('spotlight.scoring.thresholds.important', 70);

        $worthReadingThreshold = $isEarlyUser
            ? config('spotlight.scoring.thresholds.worth_reading_early', 35)
            : config('spotlight.scoring.thresholds.worth_reading', 65);

        if ($score >= $importantThreshold) {
            return 'important';
        }
        if ($score >= $worthReadingThreshold) {
            return 'worth_reading';
        }

        return null;
    }
}
