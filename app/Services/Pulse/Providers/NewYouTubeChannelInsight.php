<?php

namespace App\Services\Pulse\Providers;

use App\Models\User;
use App\Services\Pulse\Contracts\InsightProvider;
use App\Services\Pulse\DTO\Insight;
use App\Services\Pulse\DTO\PulseDataset;
use Illuminate\Support\Collection;

class NewYouTubeChannelInsight implements InsightProvider
{
    public function key(): string
    {
        return 'youtube_new_channels';
    }

    public function evaluate(User $user, PulseDataset $dataset): Insight|Collection|array|null
    {
        $count = $dataset->global->youtubePendingCount;

        if ($count === 0) {
            return null;
        }

        $names = $dataset->global->youtubeDiscoveredNames;
        $remaining = $dataset->global->youtubeRemainingCount;

        // "Tech with Tim · Fireship · Theo t3.gg (+ 2 more)"
        $namesList = implode(' · ', $names);
        if ($remaining > 0) {
            $namesList .= " (+{$remaining} more)";
        }

        $label = $count === 1
            ? '1 new YouTube channel discovered'
            : "{$count} new YouTube channels discovered";

        return new Insight(
            key: $this->key(),
            score: 60,
            title: $label,
            description_key: 'pulse.youtube.new_channels',
            rationale_key: 'pulse.youtube.rationale.new_channels',
            description_meta: ['channels' => $namesList],
            icon: 'play-circle',
            actions: [
                [
                    'label' => 'Dismiss',
                    'type' => 'dismiss',
                    'handle' => 'dismissYoutubeDiscovery', // Handled specially in PulseFeed
                ],
            ]
        );
    }
}
