<?php

namespace App\Services\Pulse\Providers;

use App\Models\User;
use App\Services\Pulse\Contracts\InsightProvider;
use App\Services\Pulse\DTO\Insight;
use App\Services\Pulse\DTO\PulseDataset;
use App\Services\Pulse\Enums\RationaleType;

class ActiveReminderInsight implements InsightProvider
{
    public function evaluate(User $user, PulseDataset $dataset): ?Insight
    {
        $count = $dataset->global->activeRemindersCount;

        if ($count < 1) {
            return null;
        }

        return new Insight(
            key: 'active_reminder',
            score: 82,
            title: 'Pending Reminders',
            description_key: 'pulse.user.active_reminders',
            description_meta: [
                'count' => $count,
            ],
            rationale_key: 'pulse.user.rationale.behavior.reminders',
            rationale_meta: [
                'count' => $count,
            ],
            rationale_type: RationaleType::BEHAVIOR,
            subjectType: 'user',
            hasSource: false,
            sourceName: null,
            icon: config('pulse.icons.active_reminder', 'lightning'),
            actions: [
                [
                    'label' => 'View Reminders',
                    'type' => 'open_url',
                    'payload' => [
                        'url' => '/reminders', // Hardcoded path instead of undefined route
                        'type' => 'list',
                        'context' => 'reminders',
                        'title' => 'Your Reminders',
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
