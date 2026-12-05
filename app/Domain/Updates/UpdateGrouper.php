<?php

namespace App\Domain\Updates;

use Illuminate\Support\Collection;

class UpdateGrouper
{
    /**
     * Groups updates into predefined buckets based on scores and flags.
     * Thresholds: Hot (65+), Worth Reading (40+)
     */
    public function group(Collection $updates, int $hotThreshold = 65): array
    {
        $groups = [
            'hot' => collect(),
            'spiking' => collect(),
            'worth_reading' => collect(),
            'others' => collect(),
        ];

        $processedIds = [];

        // 1. HOT UPDATES: High sustained engagement, "Qualified Spikes", or "Early Signals"
        $standardHot = $updates->filter(function ($u) use ($hotThreshold) {
            $labelScore = $u->intelligence_score_data['label'] ?? 0;
            $baseEngagement = $u->intelligence_score_data['engagement'] ?? 0;
            $totalCount = $u->intelligence_score_data['total_count'] ?? 0;
            $hasSpike = $u->intelligence_score_data['has_spike'] ?? false;
            $sourceAgeHours = $u->intelligence_score_data['source_age_hours'] ?? 0;

            // Hard Gate 1: Volume (Min 5 historical emails)
            if ($totalCount < 5) {
                return false;
            }

            // Hard Gate 2: Onboarding Guard (Min 12h source age)
            if ($sourceAgeHours < 12) {
                return false;
            }

            // DETERMINISTIC PATHS & PRIORITY

            // Path A: Qualified Spike (Relaxed Threshold 58 + Engagement Floor 45)
            if ($hasSpike && $labelScore >= 58 && $baseEngagement >= 45) {
                $u->intelligence_score_data['is_rising'] = true;

                return true;
            }

            // Path B: Standard High Engagement (65+)
            if ($labelScore >= $hotThreshold) {
                if (! ($u->intelligence_score_data['is_rising'] ?? false)) {
                    $u->intelligence_score_data['is_personalized'] = ($u->intelligence_score_data['affinity'] ?? 0) > 0;
                }

                return true;
            }

            return false;
        })->sortByDesc(fn ($u) => $u->intelligence_score_data['ranking'] ?? 0);

        // Path C: Early Signal Fallback (For onboarding or low-activity periods)
        $earlySignals = $updates->filter(function ($u) use ($standardHot) {
            if ($standardHot->contains('id', $u->id)) {
                return false;
            }

            $labelScore = $u->intelligence_score_data['label'] ?? 0;
            $totalCount = $u->intelligence_score_data['total_count'] ?? 0;

            // Criteria: 40+ label, 3+ volume history
            return $labelScore >= 40 && $totalCount >= 3;
        })->sortByDesc(fn ($u) => $u->intelligence_score_data['ranking'] ?? 0)
            ->take(2); // Limit to max 2 early signals

        // Tag Early Signals for UI
        foreach ($earlySignals as $u) {
            $u->intelligence_score_data['is_early_signal'] = true;
        }

        // Final Hot Group: Standard items first, then Early Signals (Append-only)
        $hot = $standardHot->take(7)->concat($earlySignals)->unique('id');

        $groups['hot'] = $hot;
        $processedIds = array_merge($processedIds, $hot->pluck('id')->toArray());

        // 2. SPIKING: Volume anomalies (Remaining spikes that didn't meet Hot standards)
        $spiking = $updates->filter(fn ($u) => ! in_array($u->id, $processedIds) && ($u->has_spike ?? false));

        $groups['spiking'] = $spiking;
        $processedIds = array_merge($processedIds, $spiking->pluck('id')->toArray());

        // 3. WORTH READING: Quality content with balanced signals
        $worthReading = $updates->filter(function ($u) use ($processedIds) {
            if (in_array($u->id, $processedIds)) {
                return false;
            }

            $score = $u->intelligence_score_data['label'] ?? 0;
            if ($score >= 40) {
                return true;
            }

            // Refined Onboarding Relaxation: 35 threshold REQUIRES min 20% read rate
            $userAgeDays = $u->intelligence_score_data['user_age_days'] ?? 30;
            $readRate = $u->intelligence_score_data['read_rate'] ?? 0;
            if ($userAgeDays < 3 && $score >= 35 && $readRate >= 0.2) {
                return true;
            }

            return false;
        });

        $groups['worth_reading'] = $worthReading;
        $processedIds = array_merge($processedIds, $worthReading->pluck('id')->toArray());

        // 4. OTHERS: Fallback items
        $others = $updates->filter(fn ($u) => ! in_array($u->id, $processedIds));

        // Internal metadata for cold start items
        foreach ($others as $item) {
            $ageFactor = $item->intelligence_score_data['age_factor'] ?? 1.0;
            if ($ageFactor < 0.9) {
                $item->intelligence_meta = ['reason' => 'cold_start'];
            }
        }

        $groups['others'] = $others;

        return $groups;
    }
}
