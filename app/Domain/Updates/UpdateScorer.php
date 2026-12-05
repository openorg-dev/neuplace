<?php

namespace App\Domain\Updates;

use Carbon\Carbon;

class UpdateScorer
{
    /**
     * Deterministic scoring (0-100)
     * Returns an array with [ranking_score, label_score, target_group]
     */
    public function score($update, array $sourceMetas = []): array
    {
        $base = (float) ($sourceMetas['base_engagement'] ?? 50.0);
        $affinity = (float) ($sourceMetas['affinity_boost'] ?? 0.0);
        $totalCount = (int) ($sourceMetas['total_count'] ?? 0);

        // 1. Freshness (30%) - Exponential Decay with 168h Cutoff
        $sentAt = data_get($update, 'sent_at') ?? data_get($update, 'created_at') ?? now();
        $sentAt = $sentAt instanceof Carbon ? $sentAt : Carbon::parse($sentAt);
        $hoursOld = abs(now()->diffInHours($sentAt));

        $cutoffHours = config('spotlight.scoring.decay.cutoff_hours', 168);
        if ($hoursOld > $cutoffHours) {
            $freshnessScore = 0;
        } else {
            // Decay over 48h to allow longer survival time for 'Worth Reading'
            $halfLife = config('spotlight.scoring.decay.half_life_hours', 48);
            $freshnessScore = exp(-$hoursOld / $halfLife) * 100;
        }

        // 2. Momentum & Trust Components
        $hasSpike = data_get($update, 'has_spike', false);

        // Spike Decay: Spikes only last X hours for "Rising" status
        $spikeValidity = config('spotlight.scoring.decay.spike_validity_hours', 12);
        $isQualifiedSpike = $hasSpike && ($hoursOld < $spikeValidity);

        $sourceCreatedAt = data_get($update, 'source.created_at');
        // Source Age (Days for factor, Hours for onboarding guard)
        $sourceAgeDays = $sourceCreatedAt ? abs(now()->diffInDays(Carbon::parse($sourceCreatedAt))) : 30;
        $sourceAgeHours = $sourceCreatedAt ? abs(now()->diffInHours(Carbon::parse($sourceCreatedAt))) : 720;

        // Non-Linear Age Factor (aggresive suppression for new sources)
        $ageFactor = min(1.0, pow(max(0.001, $sourceAgeDays) / 7, 1.5));

        // Onboarding Floor: For new users, prevent deep suppression if source has min history
        $userAgeDays = (int) ($sourceMetas['user_age_days'] ?? 30);
        if ($userAgeDays < 3 && $totalCount >= 3) {
            $ageFactor = max($ageFactor, 0.4);
        }

        // 3. Score Calculation

        // A. Base Values (Common)
        $isRead = ! empty(data_get($update, 'read_at'));
        $unreadBonus = $isRead ? 0 : 100;

        // B. Label Score (Pure signals + Personalization, modulated by Age Factor)
        // EXCLUDES: discovery bonus, spike bonus
        // Used for the 65 threshold gate
        $labelScore = ($base + $affinity) * $ageFactor;

        // C. Ranking Score (Smooth normalization for ordering)
        // INCLUDES: objective signals ONLY (base + freshness + unread)
        // Formula: 100 * (1 - e^-raw/100)
        $rankingEngagement = $base;
        $discoveryBonus = config('spotlight.scoring.bonuses.discovery', 15);
        if ($sourceAgeDays < 7) {
            $rankingEngagement += $discoveryBonus;
        } // Discovery bonus

        $spikeBonus = config('spotlight.scoring.bonuses.spike', 10);
        if ($isQualifiedSpike) {
            $rankingEngagement += $spikeBonus;
        }   // Spike bonus (Decay aware)

        $weightEng = config('spotlight.scoring.weights.engagement', 0.60);
        $weightFresh = config('spotlight.scoring.weights.freshness', 0.30);
        $weightUnread = config('spotlight.scoring.weights.unread', 0.10);

        $rawRankingScore = ($rankingEngagement * $weightEng) + ($freshnessScore * $weightFresh) + ($unreadBonus * $weightUnread);

        // The rawRankingScore is already a weighted average of 0-100 components.
        // It does not need exponential squashing. A simple cap at 100 is perfect.
        $normalizedRanking = min(100.0, $rawRankingScore);

        return [
            'ranking' => min(100.0, max(0.0, $normalizedRanking)),
            'label' => min(100.0, max(0.0, $labelScore)),
            'engagement' => $base,
            'affinity' => $affinity,
            'has_spike' => $isQualifiedSpike,
            'is_personalized' => ($base < 65 && $labelScore >= 65),
            'age_factor' => $ageFactor,
            'confidence' => min(1.0, log10(max(1, $totalCount)) / 2.5),
            'total_count' => $totalCount,
            'source_age' => $sourceAgeDays,
            'source_age_hours' => $sourceAgeHours,
        ];
    }
}
