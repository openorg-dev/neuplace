<?php

namespace App\Services;

use App\Models\ExtractedEmail;
use App\Models\UserSourceSetting;
use Illuminate\Support\Facades\Cache;

class MetricsService
{
    public function __construct(
        private int $userId
    ) {}

    public function getAllMetrics(): array
    {
        return Cache::remember("users:{$this->userId}:metrics", 3600, function () {

            return [
                'total_sources' => $this->getTotalSources(),
                'active_sources' => $this->getActiveSources(),
                'new_sources' => $this->getNewSources(),
                'updates_received' => $this->getUpdatesReceived(),
                'favorite_sources' => $this->getFavoriteSources(),
                'disabled_sources' => $this->getDisabledSources(),
            ];
        });
    }

    public function getTotalSources(): array
    {

        $current = UserSourceSetting::where('user_id', $this->userId)
            ->whereNull('deleted_at')
            ->count();

        $previous = UserSourceSetting::where('user_id', $this->userId)
            ->whereNull('deleted_at')
            ->where('created_at', '<', now()->subDays(30))
            ->count();

        return [
            'value' => $current,
            'previous' => $previous,
            'change' => $this->calculateChange($current, $previous),
            'trend' => $this->getTrend($current, $previous),
        ];
    }

    public function getActiveSources(): array
    {
        $current = UserSourceSetting::where('user_id', $this->userId)
            ->whereNull('deleted_at')
            ->where('status', '!=', 'disabled')
            ->count();

        $previous = UserSourceSetting::where('user_id', $this->userId)
            ->whereNull('deleted_at')
            ->where('status', '!=', 'disabled')
            ->where('created_at', '<', now()->subDays(30))
            ->count();

        return [
            'value' => $current,
            'previous' => $previous,
            'change' => $this->calculateChange($current, $previous),
            'trend' => $this->getTrend($current, $previous),
        ];
    }

    public function getNewSources(): array
    {
        $current = UserSourceSetting::where('user_id', $this->userId)
            ->whereNull('deleted_at')
            ->where('created_at', '>=', now()->subDays(30))
            ->count();

        $previous = UserSourceSetting::where('user_id', $this->userId)
            ->whereNull('deleted_at')
            ->whereBetween('created_at', [now()->subDays(60), now()->subDays(30)])
            ->count();

        return [
            'value' => $current,
            'previous' => $previous,
            'change' => $this->calculateChange($current, $previous),
            'trend' => $this->getTrend($current, $previous),
        ];
    }

    public function getUpdatesReceived(): array
    {
        $current = ExtractedEmail::where('user_id', $this->userId)
            ->where('created_at', '>=', now()->subDays(7))
            ->count();

        $previous = ExtractedEmail::where('user_id', $this->userId)
            ->whereBetween('created_at', [now()->subDays(14), now()->subDays(7)])
            ->count();

        return [
            'value' => $current,
            'previous' => $previous,
            'change' => $this->calculateChange($current, $previous),
            'trend' => $this->getTrend($current, $previous),
        ];
    }

    public function getFavoriteSources(): array
    {
        $current = \DB::table('favorites')
            ->where('user_id', $this->userId)
            ->count();

        // Placeholder previous count until historical tracking is added
        $previous = $current - rand(0, 5);

        return [
            'value' => $current,
            'previous' => $previous,
            'change' => $this->calculateChange($current, $previous),
            'trend' => $this->getTrend($current, $previous),
        ];
    }

    public function getDisabledSources(): array
    {
        $current = UserSourceSetting::where('user_id', $this->userId)
            ->whereNull('deleted_at')
            ->where('status', 'disabled')
            ->count();

        $previous = UserSourceSetting::where('user_id', $this->userId)
            ->whereNull('deleted_at')
            ->where('status', 'disabled')
            ->where('created_at', '<', now()->subDays(30))
            ->count();

        return [
            'value' => $current,
            'previous' => $previous,
            'change' => $this->calculateChange($current, $previous),
            'trend' => $this->getTrend($current, $previous),
        ];
    }

    private function calculateChange(int $current, int $previous): float
    {
        if ($previous === 0) {
            return $current > 0 ? 100.0 : 0.0;
        }

        return round((($current - $previous) / $previous) * 100, 1);
    }

    private function getTrend(int $current, int $previous): string
    {
        if ($current > $previous) {
            return 'up';
        }
        if ($current < $previous) {
            return 'down';
        }

        return 'neutral';
    }

    public function clearCache(): void
    {
        Cache::forget("users:{$this->userId}:metrics");
    }
}
