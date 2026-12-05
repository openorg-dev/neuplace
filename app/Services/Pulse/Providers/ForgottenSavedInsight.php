<?php

namespace App\Services\Pulse\Providers;

use App\Models\User;
use App\Services\Pulse\Contracts\InsightProvider;
use App\Services\Pulse\DTO\Insight;
use App\Services\Pulse\DTO\PulseDataset;
use App\Services\Pulse\Enums\RationaleType;

class ForgottenSavedInsight implements InsightProvider
{
    public function evaluate(User $user, PulseDataset $dataset): ?Insight
    {
        $count = $dataset->global->forgottenSavedCount;

        if ($count <= 0) {
            return null;
        }

        return new Insight(
            key: 'forgotten_saved',
            score: 75,
            title: 'Saved for Later?',
            description_key: 'pulse.user.forgotten_saved',
            description_meta: [
                'count' => $count,
            ],
            rationale_key: 'pulse.user.rationale.forgotten',
            rationale_meta: [],
            rationale_type: RationaleType::BEHAVIOR,
            subjectType: 'user',
            hasSource: false,
            sourceName: null,
            icon: config('pulse.icons.forgotten_saved', 'lightning'),
            actions: [
                [
                    'label' => 'Review saved items',
                    'type' => 'open_url',
                    'payload' => [
                        'url' => route('saved.viewer', ['unread_only' => 1]),
                        'type' => 'list',
                        'context' => 'saved',
                        'title' => 'Saved Updates',
                    ],
                ],
                [
                    'label' => 'Dismiss',
                    'type' => 'dismiss',
                    'payload' => [],
                ],
            ],
        );
    }
}
