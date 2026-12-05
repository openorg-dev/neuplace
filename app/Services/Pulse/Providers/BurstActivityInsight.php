<?php

namespace App\Services\Pulse\Providers;

use App\Models\Source;
use App\Models\User;
use App\Services\Pulse\Contracts\InsightProvider;
use App\Services\Pulse\DTO\Insight;
use App\Services\Pulse\DTO\PulseDataset;
use App\Services\Pulse\Enums\RationaleType;

class BurstActivityInsight implements InsightProvider
{
    public function evaluate(User $user, PulseDataset $dataset): ?Insight
    {
        $threshold = 5;
        $windowHours = 24;

        // 🛡️ IN-MEMORY: Find the highest burst
        $burstMetric = $dataset->sources
            ->where('last24hCount', '>=', $threshold)
            ->sortByDesc('last24hCount')
            ->first();

        if (! $burstMetric) {
            return null;
        }

        /** @var Source $source */
        $source = $dataset->sourcesMeta->firstWhere('id', $burstMetric->sourceId);
        if (! $source) {
            return null;
        }

        // 🛡️ MATHEMATICAL SIGNAL GUARD (v2.8)
        $daysActive = $burstMetric->firstSeen ? max(1, $burstMetric->firstSeen->diffInDays(now())) : 1;

        // Eligibility: 3 days history AND 5+ total data points
        if ($daysActive < 3 || $burstMetric->totalCount < 5) {
            return null;
        }

        $dailyAverage = $burstMetric->totalCount / $daysActive;
        $ratio = $burstMetric->last24hCount / max(1, $dailyAverage);

        // Baseline Guard: Ratio MUST be >= 1.1x
        if ($ratio < 1.1) {
            return null;
        }

        return new Insight(
            key: 'burst_activity',
            score: 100,
            title: 'Activity Spike',
            description_key: 'pulse.activity.burst',
            description_meta: [
                'count' => $burstMetric->last24hCount,
                'hours' => $windowHours,
            ],
            rationale_key: 'pulse.activity.rationale.growth',
            rationale_meta: [
                'ratio' => $ratio,
            ],
            rationale_type: RationaleType::GROWTH,
            subjectType: 'source',
            hasSource: true,
            sourceName: $source->display_name,
            sourceSlug: $source->slug,
            icon: config('pulse.icons.burst_activity', 'lightning'),
            actions: [
                [
                    'label' => 'Review',
                    'type' => 'open_source',
                    'payload' => ['source_id' => $source->id, 'slug' => $source->slug],
                ],
                [
                    'label' => 'Dismiss',
                    'type' => 'dismiss',
                    'payload' => [],
                ],
            ],
            sourceId: $source->id
        );
    }
}
