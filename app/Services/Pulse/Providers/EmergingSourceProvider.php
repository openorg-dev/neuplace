<?php

namespace App\Services\Pulse\Providers;

use App\Models\Source;
use App\Models\User;
use App\Services\Pulse\Contracts\InsightProvider;
use App\Services\Pulse\DTO\Insight;
use App\Services\Pulse\DTO\PulseDataset;
use App\Services\Pulse\Enums\RationaleType;

class EmergingSourceProvider implements InsightProvider
{
    public function evaluate(User $user, PulseDataset $dataset): ?Insight
    {
        $maxAgeDays = 3;
        $minGrowthRatio = 1.5;
        $minTotalCount = 5;
        $minAbsoluteIncrease = 3;

        // 🛡️ DATASET ONLY: Find candidate sources matching the age signature
        $candidateMetric = $dataset->sources
            ->filter(function ($m) use ($maxAgeDays) {
                if (! $m->firstSeen) {
                    return false;
                }
                $hoursOld = $m->firstSeen->diffInHours(now());
                $daysOld = $m->firstSeen->diffInDays(now());

                return $hoursOld >= 24 && $daysOld < $maxAgeDays;
            })
            ->where('totalCount', '>=', $minTotalCount)
            ->sortByDesc('last24hCount')
            ->first();

        if (! $candidateMetric) {
            return null;
        }

        $daysActive = max(1, $candidateMetric->firstSeen->diffInDays(now()));
        $previousActivity = $candidateMetric->totalCount - $candidateMetric->last24hCount;
        $previousAvg = $previousActivity / $daysActive;

        // 🛡️ MATHEMATICAL GUARDS (v2.8)
        $growthRatio = $candidateMetric->last24hCount / max(1, $previousAvg);
        $absoluteIncrease = $candidateMetric->last24hCount - $previousAvg;

        if ($growthRatio < $minGrowthRatio || $absoluteIncrease < $minAbsoluteIncrease) {
            return null;
        }

        /** @var Source $source */
        $source = $dataset->sourcesMeta->firstWhere('id', $candidateMetric->sourceId);
        if (! $source) {
            return null;
        }

        return new Insight(
            key: 'emerging_source',
            score: 85,
            title: 'Emerging Source',
            description_key: 'pulse.growth.emerging',
            description_meta: [
                'source' => $source->display_name,
            ],
            rationale_key: 'pulse.growth.rationale.emerging',
            rationale_meta: [
                'ratio' => $growthRatio,
                'count' => $candidateMetric->last24hCount,
            ],
            rationale_type: RationaleType::GROWTH,
            subjectType: 'source',
            hasSource: true,
            sourceName: $source->display_name,
            sourceSlug: $source->slug,
            icon: config('pulse.icons.emerging_source', 'lightning'),
            actions: [
                [
                    'label' => 'Explore Content',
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
