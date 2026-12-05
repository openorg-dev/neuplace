<?php

namespace App\Services\Pulse\Providers;

use App\Models\Source;
use App\Models\User;
use App\Services\Pulse\Contracts\InsightProvider;
use App\Services\Pulse\DTO\Insight;
use App\Services\Pulse\DTO\PulseDataset;
use App\Services\Pulse\Enums\RationaleType;

class OldSourceInsight implements InsightProvider
{
    public function evaluate(User $user, PulseDataset $dataset): ?Insight
    {
        $daysThreshold = 21;

        // 🛡️ IN-MEMORY: Find a source that has been silent for at least 21 days
        $inactiveMetric = $dataset->sources
            ->filter(fn ($m) => $m->lastSent && $m->lastSent->diffInDays(now()) >= $daysThreshold)
            ->sortBy('lastSent')
            ->first();

        if (! $inactiveMetric) {
            return null;
        }

        /** @var Source $source */
        $source = $dataset->sourcesMeta->firstWhere('id', $inactiveMetric->sourceId);
        if (! $source) {
            return null;
        }

        $inactiveDays = (int) $inactiveMetric->lastSent->diffInDays(now());

        return new Insight(
            key: 'old_source',
            score: 20,
            title: 'Long time no see',
            description_key: 'pulse.source.inactive',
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
            icon: config('pulse.icons.old_source', 'lightning'),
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
