<?php

namespace App\Services\Pulse\Providers;

use App\Models\Source;
use App\Models\User;
use App\Services\Pulse\Contracts\InsightProvider;
use App\Services\Pulse\DTO\Insight;
use App\Services\Pulse\DTO\PulseDataset;
use App\Services\Pulse\Enums\RationaleType;

class UnreadOverloadInsight implements InsightProvider
{
    public function evaluate(User $user, PulseDataset $dataset): ?Insight
    {
        $threshold = config('pulse.overload_unread_threshold', 20);

        $overloadedMetric = $dataset->sources
            ->where('unreadCount', '>=', $threshold)
            ->sortByDesc('unreadCount')
            ->first();

        if (! $overloadedMetric) {
            return null;
        }

        /** @var Source $source */
        $source = $dataset->sourcesMeta->firstWhere('id', $overloadedMetric->sourceId);
        if (! $source) {
            return null;
        }

        return new Insight(
            key: 'unread_overload',
            score: 72,
            title: 'Unread Overload',
            description_key: 'pulse.source.unread_overload',
            description_meta: [
                'count' => $overloadedMetric->unreadCount,
            ],
            rationale_key: 'pulse.source.rationale.behavior.overload',
            rationale_meta: [
                'count' => $overloadedMetric->unreadCount,
            ],
            rationale_type: RationaleType::BEHAVIOR,
            subjectType: 'source',
            hasSource: true,
            sourceName: $source->display_name,
            sourceSlug: $source->slug,
            icon: config('pulse.icons.unread_overload', 'lightning'),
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
