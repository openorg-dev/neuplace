<?php

declare(strict_types=1);

namespace App\Enums;

enum AiConnectionStatus: string
{
    case NotConfigured = 'not_configured';
    case Untested = 'untested';
    case Failed = 'failed';
    case Healthy = 'healthy';

    public function label(): string
    {
        return match ($this) {
            self::NotConfigured => 'Not connected',
            self::Untested => 'Not tested',
            self::Failed => 'Connection failed',
            self::Healthy => 'Connected',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::NotConfigured => 'orange',
            self::Untested => 'zinc',
            self::Failed => 'red',
            self::Healthy => 'emerald',
        };
    }
}
