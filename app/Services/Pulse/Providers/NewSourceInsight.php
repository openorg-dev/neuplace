<?php

namespace App\Services\Pulse\Providers;

use App\Models\Source;
use App\Models\User;
use App\Services\Pulse\Contracts\InsightProvider;
use App\Services\Pulse\DTO\Insight;
use App\Services\Pulse\DTO\PulseDataset;
use App\Services\Pulse\Enums\RationaleType;

class NewSourceInsight implements InsightProvider
{
    public function evaluate(User $user, PulseDataset $dataset): ?Insight
    {
        $maxAgeHours = 24;

        // 🛡️ Find sources added within the last 24 hours
        $candidateMetric = $dataset->sources
            ->filter(function ($m) use ($maxAgeHours) {
                if (! $m->firstSeen) {
                    return false;
                }

                return $m->firstSeen->diffInHours(now()) < $maxAgeHours && $m->last24hCount > 0;
            })
            ->sortByDesc('last24hCount')
            ->first();

        if (! $candidateMetric) {
            return null;
        }

        /** @var Source $source */
        $source = $dataset->sourcesMeta->firstWhere('id', $candidateMetric->sourceId);
        if (! $source) {
            return null;
        }

        return new Insight(
            key: 'new_source',
            score: 95,
            title: 'New Source Added',
            description_key: 'pulse.source.new_source',
            description_meta: [
                'source' => $source->display_name,
                'count' => $candidateMetric->last24hCount,
            ],
            rationale_key: 'pulse.source.rationale.temporal.new_source',
            rationale_meta: [],
            rationale_type: RationaleType::TEMPORAL,
            subjectType: 'source',
            hasSource: true,
            sourceName: $source->display_name,
            sourceSlug: $source->slug,
            icon: config('pulse.icons.new_source', 'sparkle'),
            actions: [
                [
                    'label' => 'View Updates',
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
