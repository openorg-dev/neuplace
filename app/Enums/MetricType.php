<?php

namespace App\Enums;

enum MetricType: string
{
    case TOTAL_SOURCES = 'total_sources';
    case ACTIVE_SOURCES = 'active_sources';
    case NEW_SOURCES = 'new_sources';
    case UPDATES_RECEIVED = 'updates_received';
    case FAVORITE_SOURCES = 'favorite_sources';
    case MUTED_SOURCES = 'disabled_sources';

    public function label(): string
    {
        return match ($this) {
            self::TOTAL_SOURCES => 'Total Sources',
            self::ACTIVE_SOURCES => 'Active Sources',
            self::NEW_SOURCES => 'New Sources',
            self::UPDATES_RECEIVED => 'Updates Received',
            self::FAVORITE_SOURCES => 'Favorite Sources',
            self::MUTED_SOURCES => 'Muted Sources',
        };
    }

    public function icon(): string
    {
        return match ($this) {
            self::TOTAL_SOURCES => 'chart-bar',
            self::ACTIVE_SOURCES => 'play-circle',
            self::NEW_SOURCES => 'sparkles',
            self::UPDATES_RECEIVED => 'envelope',
            self::FAVORITE_SOURCES => 'star',
            self::MUTED_SOURCES => 'speaker-x-mark',
        };
    }

    public function benchmarkLabel(): string
    {
        return match ($this) {
            self::UPDATES_RECEIVED => 'vs Last Week',
            default => 'vs Last Month',
        };
    }
}
