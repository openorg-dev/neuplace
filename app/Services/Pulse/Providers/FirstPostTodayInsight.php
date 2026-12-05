<?php

namespace App\Services\Pulse\Providers;

use App\Models\Source;
use App\Models\User;
use App\Services\Pulse\Contracts\InsightProvider;
use App\Services\Pulse\DTO\Insight;
use App\Services\Pulse\DTO\PulseDataset;
use App\Services\Pulse\Enums\RationaleType;

class FirstPostTodayInsight implements InsightProvider
{
    public function evaluate(User $user, PulseDataset $dataset): ?Insight
    {
        // 🛡️ IN-MEMORY: Find the source that posted the very first update today
        $firstTodayMetric = $dataset->sources
            ->filter(fn ($m) => $m->firstSeen && $m->firstSeen->isToday())
            ->sortBy('firstSeen')
            ->first();

        if (! $firstTodayMetric) {
            return null;
        }

        /** @var Source $source */
        $source = $dataset->sourcesMeta->firstWhere('id', $firstTodayMetric->sourceId);
        if (! $source) {
            return null;
        }

        // 🛡️ Conflict Suppression: If this is a 'Comeback', the 'First Post' is redundant.
        // Logic aligned with ComebackSourceInsight thresholds (30 days).
        $isOldSource = $source->created_at && $source->created_at->lt(now()->subDays(30));
        $hasInactivityGap = $firstTodayMetric->lastBeforeToday === null ||
                            $firstTodayMetric->lastBeforeToday->diffInDays(now()) > 30;

        if ($isOldSource && $hasInactivityGap) {
            return null;
        }

        return new Insight(
            key: 'first_post_today',
            score: 40,
            title: 'Morning Coffee',
            description_key: 'pulse.source.morning',
            description_meta: [],
            rationale_key: 'pulse.source.rationale.temporal.first',
            rationale_meta: [],
            rationale_type: RationaleType::TEMPORAL,
            subjectType: 'source',
            hasSource: true,
            sourceName: $source->display_name,
            sourceSlug: $source->slug,
            icon: config('pulse.icons.first_post_today', 'lightning'),
            actions: [
                [
                    'label' => 'Dive in',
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
