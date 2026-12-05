<?php

namespace App\Services\Pulse\Providers;

use App\Models\Source;
use App\Models\User;
use App\Services\Pulse\Contracts\InsightProvider;
use App\Services\Pulse\DTO\Insight;
use App\Services\Pulse\DTO\PulseDataset;
use App\Services\Pulse\Enums\RationaleType;

class ComebackSourceInsight implements InsightProvider
{
    public function evaluate(User $user, PulseDataset $dataset): ?Insight
    {
        // 🛡️ IN-MEMORY: Find a source that posted today after a long period of inactivity
        $comebackMetric = $dataset->sources
            ->filter(function ($metric) use ($dataset) {
                /** @var Source $source */
                $source = $dataset->sourcesMeta->firstWhere('id', $metric->sourceId);
                if (! $source) {
                    return false;
                }

                $isOldSource = $source->created_at && $source->created_at->lt(now()->subDays(30));

                $hasInactivityGap = $metric->lastBeforeToday === null ||
                  $metric->lastBeforeToday->diffInDays(now()) > 30;

                return $metric->todayCount > 0 && $isOldSource && $hasInactivityGap;
            })
            ->first();

        if (! $comebackMetric) {
            return null;
        }

        /** @var Source $source */
        $source = $dataset->sourcesMeta->firstWhere('id', $comebackMetric->sourceId);
        if (! $source) {
            return null;
        }

        $inactiveDays = $comebackMetric->lastBeforeToday
          ? (int) $comebackMetric->lastBeforeToday->diffInDays(now())
          : 30;

        return new Insight(
            key: 'comeback_source',
            score: 80,
            title: 'Welcome Back',
            description_key: 'pulse.source.comeback',
            description_meta: [
                'days' => $inactiveDays,
            ],
            rationale_key: 'pulse.source.rationale.temporal.silence',
            rationale_meta: [
                'days' => $inactiveDays,
            ],
            rationale_type: RationaleType::TEMPORAL,
            subjectType: 'source',
            hasSource: true,
            sourceName: $source->display_name,
            sourceSlug: $source->slug,
            icon: config('pulse.icons.comeback_source', 'lightning'),
            actions: [
                [
                    'label' => 'Check it out',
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
