<?php

namespace App\Services\Pulse\Providers;

use App\Models\Source;
use App\Models\User;
use App\Services\Pulse\Contracts\InsightProvider;
use App\Services\Pulse\DTO\Insight;
use App\Services\Pulse\DTO\PulseDataset;
use App\Services\Pulse\Enums\RationaleType;

class MissedHighValueProvider implements InsightProvider
{
    public function evaluate(User $user, PulseDataset $dataset): ?Insight
    {
        $triggerThreshold = 3;
        $maintenanceThreshold = 1;

        // 🛡️ DATASET ONLY: Find source with unread high-value items
        $candidateMetric = $dataset->sources
            ->where('unreadHighValueCount', '>=', $maintenanceThreshold)
            ->sortByDesc('unreadHighValueCount')
            ->first();

        if (! $candidateMetric) {
            return null;
        }

        // Score based on count: High priority if >= 3, lower if decaying
        $score = $candidateMetric->unreadHighValueCount >= $triggerThreshold ? 90 : 40;

        /** @var Source $source */
        $source = $dataset->sourcesMeta->firstWhere('id', $candidateMetric->sourceId);
        if (! $source) {
            return null;
        }

        return new Insight(
            key: 'missed_high_value',
            score: $score, // High severity recovery signal or lower priority decay
            title: 'Missed Updates',
            description_key: 'pulse.behavior.missed_high_value',
            description_meta: [
                'source' => $source->display_name,
                'count' => $candidateMetric->unreadHighValueCount,
            ],
            rationale_key: 'pulse.behavior.rationale.high_value',
            rationale_meta: [
                'count' => $candidateMetric->unreadHighValueCount,
            ],
            rationale_type: RationaleType::BEHAVIOR,
            subjectType: 'user',
            hasSource: true,
            sourceName: $source->display_name,
            sourceSlug: $source->slug,
            icon: config('pulse.icons.missed_high_value', 'lightning'),
            actions: [
                [
                    'label' => 'Review Updates',
                    'type' => 'open_source',
                    'payload' => ['source_id' => $source->id, 'slug' => $source->slug, 'filter' => 'high_value'],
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
