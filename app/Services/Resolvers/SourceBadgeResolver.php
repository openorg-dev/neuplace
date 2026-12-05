<?php

namespace App\Services\Resolvers;

use App\DTOs\SourceInsightsDTO;
use App\Models\Source;
use App\Models\User;

class SourceBadgeResolver
{
    /**
     * Resolves the most appropriate badge for a source based on priority rules.
     */
    public function resolve(Source $source, ?SourceInsightsDTO $insights, ?User $user = null, bool $isBackfill = false, bool $isPrimary = false): array
    {
        if (! $insights) {
            return $this->format('', '');
        }

        // 1. New (Discovery) - Highest priority for freshly integrated channels
        if ($this->isNew($insights)) {
            return $this->format('New', '');
        }

        // 2. Spiking (Anomalous activity)
        $hasHistory = isset($insights->has_enough_history) && $insights->has_enough_history;
        if ($hasHistory && $this->isSpiking($insights)) {
            return $this->format('Spiking', '');
        }

        // 3. Trending (Consistent high volume)
        if ($this->isTrending($insights)) {
            return $this->format('Trending', '');
        }

        // 4. Emerging (High signal cold-start)
        if (isset($insights->is_emerging) && $insights->is_emerging) {
            return $this->format('Emerging', '');
        }

        // 6. Hidden Gem (Quality @ Low Volume)
        if ($this->isHiddenGem($insights)) {
            return $this->format('Worth a look', '');
        }

        // 7. Standard High Signal (Default for primary actionable sources)
        if (! $isBackfill && ($insights->spotlight_score ?? 0) >= 0.4) {
            return $this->format('Strong Signal', '');
        }

        // 8. Recommended (Fallback for primary sources with no specific signal)
        if ($isPrimary) {
            return $this->format('Recommended', '');
        }

        // Default for backfill if no other badge matches
        if ($isBackfill) {
            if (($insights->engagement_rate ?? 0) > 0.1) {
                return $this->format('High Engagement', '');
            }

            return $this->format('Recommended', '');
        }

        return $this->format('', '');
    }

    private function isSpiking(SourceInsightsDTO $insights): bool
    {
        return ($insights->momentum_6h ?? 0) >= 2.0;
    }

    private function isTrending(SourceInsightsDTO $insights): bool
    {
        return ($insights->momentum_6h ?? 0) >= 1.2 || ($insights->normalized_activity ?? 0) >= 1.5;
    }

    private function isNew(SourceInsightsDTO $insights): bool
    {
        return $insights->is_fresh ?? false;
    }

    private function isHiddenGem(SourceInsightsDTO $insights): bool
    {
        return ($insights->normalized_activity ?? 0) >= 1.1
          && ($insights->engagement_delta ?? 0) > 0.05;
    }

    private function format(string $label, string $color): array
    {
        return [
            'label' => $label,
            'color' => $color,
        ];
    }
}
