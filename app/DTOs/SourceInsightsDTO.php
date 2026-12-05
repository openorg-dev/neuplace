<?php

namespace App\DTOs;

class SourceInsightsDTO
{
    public function __construct(
        public int $source_id,
        public int $total_updates_count,
        public int $unread_updates_count,
        public int $new_updates_count,
        public float $engagement_rate,
        public string $engagement_label, // 'Low', 'Medium', 'High'
        public string $activity_label,   // 'Low', 'Medium', 'High'
        public float $momentum_6h = 0.0,
        public float $normalized_activity = 0.0,
        public float $engagement_delta = 0.0,
        public float $spotlight_score = 0.0,
        public array $top_signals = [],
        public bool $is_fresh = false,
        public bool $has_enough_history = false,
        public bool $is_emerging = false,
        public array $activity_stats = [0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0] // 14 points (7 days x 2 segments)
    ) {}

    public static function fromArray(array $data): self
    {
        return new self(
            source_id: $data['source_id'],
            total_updates_count: $data['total_updates_count'] ?? 0,
            unread_updates_count: $data['unread_updates_count'] ?? 0,
            new_updates_count: $data['new_updates_count'] ?? 0,
            engagement_rate: $data['engagement_rate'] ?? 0.0,
            engagement_label: $data['engagement_label'] ?? 'Low',
            activity_label: $data['activity_label'] ?? 'Normal',
            momentum_6h: $data['momentum_6h'] ?? 0.0,
            normalized_activity: $data['normalized_activity'] ?? 0.0,
            engagement_delta: $data['engagement_delta'] ?? 0.0,
            spotlight_score: $data['spotlight_score'] ?? 0.0,
            top_signals: $data['top_signals'] ?? [],
            is_fresh: $data['is_fresh'] ?? false,
            has_enough_history: $data['has_enough_history'] ?? false,
            is_emerging: $data['is_emerging'] ?? false,
            activity_stats: $data['activity_stats'] ?? [0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0]
        );
    }
}
