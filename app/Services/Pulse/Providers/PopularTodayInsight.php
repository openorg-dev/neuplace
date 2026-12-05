<?php

namespace App\Services\Pulse\Providers;

use App\Models\Source;
use App\Models\User;
use App\Services\Pulse\Contracts\InsightProvider;
use App\Services\Pulse\DTO\Insight;
use App\Services\Pulse\DTO\PulseDataset;
use App\Services\Pulse\Enums\RationaleType;

class PopularTodayInsight implements InsightProvider
{
    public function evaluate(User $user, PulseDataset $dataset): ?Insight
    {
        $threshold = 5;

        // 🛡️ IN-MEMORY: Find the source with the most updates today
        $popularMetric = $dataset->sources
            ->where('todayCount', '>', $threshold)
            ->sortByDesc('todayCount')
            ->first();

        if (! $popularMetric) {
            return null;
        }

        /** @var Source $source */
        $source = $dataset->sourcesMeta->firstWhere('id', $popularMetric->sourceId);
        if (! $source) {
            return null;
        }

        // 🛡️ MATHEMATICAL SIGNAL GUARD (v2.8)
        $daysActive = $popularMetric->firstSeen ? max(1, $popularMetric->firstSeen->diffInDays(now())) : 1;
        if ($daysActive < 3 || $popularMetric->totalCount < 5) {
            return null;
        }

        $dailyAverage = $popularMetric->totalCount / $daysActive;
        $ratio = $popularMetric->todayCount / max(1, $dailyAverage);

        if ($ratio < 1.1) {
            return null;
        }

        return new Insight(
            key: 'popular_today',
            score: 70,
            title: 'Trending',
            description_key: 'pulse.activity.trending',
            description_meta: [
                'count' => $popularMetric->todayCount,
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
            icon: config('pulse.icons.popular_today', 'lightning'),
            actions: [
                [
                    'label' => 'See why',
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
