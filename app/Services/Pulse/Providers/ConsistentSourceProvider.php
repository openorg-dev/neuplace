<?php

namespace App\Services\Pulse\Providers;

use App\Models\Source;
use App\Models\User;
use App\Services\Pulse\Contracts\InsightProvider;
use App\Services\Pulse\DTO\Insight;
use App\Services\Pulse\DTO\PulseDataset;
use App\Services\Pulse\Enums\RationaleType;

class ConsistentSourceProvider implements InsightProvider
{
    public function evaluate(User $user, PulseDataset $dataset): ?Insight
    {
        $engagementFloor = 10;
        $dominanceFactor = 1.2;

        // 🛡️ CALCULATE BASELINE (Trimmed Mean: Avg of Top 50% non-zero sources)
        $activeScores = $dataset->sources
            ->pluck('engagementScore7d')
            ->filter(fn ($score) => $score > 0)
            ->sortDesc();

        if ($activeScores->isEmpty()) {
            return null;
        }

        $topHalf = $activeScores->take(max(1, (int) ceil($activeScores->count() / 2)));
        $baseline = $topHalf->avg();

        // 🛡️ FIND CANDIDATE: Strongest engagement above floor and relative baseline
        $candidate = $dataset->sources
            ->where('engagementScore7d', '>=', $engagementFloor)
            ->where('engagementScore7d', '>=', $baseline * $dominanceFactor)
            ->sortByDesc('engagementScore7d')
            ->first();

        if (! $candidate) {
            return null;
        }

        /** @var Source $source */
        $source = $dataset->sourcesMeta->firstWhere('id', $candidate->sourceId);
        if (! $source) {
            return null;
        }

        return new Insight(
            key: 'consistent_source',
            score: 80, // High personalization score
            title: 'Consistent Engagement',
            description_key: 'pulse.behavior.consistent',
            description_meta: [
                'source' => $source->display_name,
            ],
            rationale_key: 'pulse.behavior.rationale.consistent',
            rationale_meta: [
                'score' => $candidate->engagementScore7d,
            ],
            rationale_type: RationaleType::BEHAVIOR,
            subjectType: 'user',
            hasSource: true,
            sourceName: $source->display_name,
            sourceSlug: $source->slug,
            icon: config('pulse.icons.consistent_source', 'lightning'),
            actions: [
                [
                    'label' => 'Review Signals',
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
