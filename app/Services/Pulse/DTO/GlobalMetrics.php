<?php

namespace App\Services\Pulse\DTO;

class GlobalMetrics
{
    public function __construct(
        public int $totalEmails,
        public int $unreadCount,
        public int $savedCount,
        public int $forgottenSavedCount,
        public int $todayTotal,
        public int $activeRemindersCount,
        public int $engagedCount7d = 0,
        public int $youtubePendingCount = 0,
        public array $youtubeDiscoveredNames = [],
        public int $youtubeRemainingCount = 0,
    ) {}

    public static function fromArray(array $data): self
    {
        return new self(
            totalEmails: (int) $data['total'],
            unreadCount: (int) $data['unread'],
            savedCount: (int) $data['saved'],
            forgottenSavedCount: (int) ($data['forgotten_saved'] ?? 0),
            todayTotal: (int) $data['today'],
            activeRemindersCount: (int) ($data['active_reminders'] ?? 0),
            engagedCount7d: (int) ($data['global_engaged_7d'] ?? 0),
            youtubePendingCount: (int) ($data['youtube_pending_count'] ?? 0),
            youtubeDiscoveredNames: (array) ($data['youtube_discovered_names'] ?? []),
            youtubeRemainingCount: (int) ($data['youtube_remaining_count'] ?? 0),
        );
    }
}
