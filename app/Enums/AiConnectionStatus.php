<?php

declare(strict_types=1);

namespace App\Enums;

enum AiConnectionStatus: string
{
    case NotConfigured = 'not_configured';
    case Untested = 'untested';
    case Failed = 'failed';
    case Healthy = 'healthy';
}
