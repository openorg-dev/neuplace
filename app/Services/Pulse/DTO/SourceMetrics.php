<?php

namespace App\Services\Pulse\DTO;

use Carbon\Carbon;

class SourceMetrics
{
    public function __construct(
        public int $sourceId,
        public int $totalCount,
        public int $readCount,
        public int $unreadCount,
        public int $engagedCount,
        public int $reminderCount,
        public ?Carbon $lastSent,
        public ?Carbon $firstSeen,
        public ?Carbon $lastBeforeToday,
        public int $todayCount,
        public int $last24hCount,
        public int $engagementScore7d = 0,
        public int $unreadHighValueCount = 0,
    ) {}

    public static function fromArray(array $data): self
    {
        return new self(
            sourceId: (int) $data['source_id'],
            totalCount: (int) $data['total_count'],
            readCount: (int) $data['read_count'],
            unreadCount: (int) $data['unread_count'],
            engagedCount: (int) $data['engaged_count'],
            reminderCount: (int) $data['reminder_count'],
            lastSent: $data['last_sent'] ? Carbon::parse($data['last_sent']) : null,
            firstSeen: $data['first_seen'] ? Carbon::parse($data['first_seen']) : null,
            lastBeforeToday: $data['last_before_today'] ? Carbon::parse($data['last_before_today']) : null,
            todayCount: (int) $data['today_count'],
            last24hCount: (int) $data['last_24h_count'],
            engagementScore7d: (int) ($data['engagement_score_7d'] ?? 0),
            unreadHighValueCount: (int) ($data['unread_high_value_count'] ?? 0),
        );
    }
}
