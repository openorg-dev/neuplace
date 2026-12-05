<?php

namespace App\Services\Pulse\Providers;

use App\Models\Source;
use App\Models\User;
use App\Services\Pulse\Contracts\InsightProvider;
use App\Services\Pulse\DTO\Insight;
use App\Services\Pulse\DTO\PulseDataset;
use App\Services\Pulse\Enums\RationaleType;

class GhostingSourceInsight implements InsightProvider
{
    public function evaluate(User $user, PulseDataset $dataset): ?Insight
    {
        $readRateThreshold = config('pulse.ghosting_read_rate_threshold', 0.10);
        $minEmails = config('pulse.ghosting_min_emails', 10);
        $minDays = config('pulse.ghosting_min_days', 14);

        $ghostMetric = $dataset->sources
            ->filter(function ($metric) use ($minEmails, $minDays, $readRateThreshold) {
                $daysActive = $metric->firstSeen ? max(1, $metric->firstSeen->diffInDays(now())) : 1;
                $readRate = $metric->totalCount > 0 ? $metric->readCount / $metric->totalCount : 0;

                return $daysActive >= $minDays
                    && $metric->totalCount >= $minEmails
                    && $readRate < $readRateThreshold;
            })
            ->sortByDesc('totalCount')
            ->first();

        if (! $ghostMetric) {
            return null;
        }

        /** @var Source $source */
        $source = $dataset->sourcesMeta->firstWhere('id', $ghostMetric->sourceId);
        if (! $source) {
            return null;
        }

        $readRatePercentage = round(($ghostMetric->readCount / $ghostMetric->totalCount) * 100);

        return new Insight(
            key: 'ghosting_source',
            score: 65,
            title: 'Low Engagement',
            description_key: 'pulse.source.ghosting',
            description_meta: [],
            rationale_key: 'pulse.source.rationale.behavior.ghosting',
            rationale_meta: [
                'rate' => $readRatePercentage,
            ],
            rationale_type: RationaleType::BEHAVIOR,
            subjectType: 'source',
            hasSource: true,
            sourceName: $source->display_name,
            sourceSlug: $source->slug,
            icon: config('pulse.icons.ghosting_source', 'lightning'),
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
