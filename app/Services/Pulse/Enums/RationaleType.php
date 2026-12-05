<?php

namespace App\Services\Pulse\Enums;

enum RationaleType: string
{
    /**
     * Comparative growth/velocity metrics (e.g., 3.2x higher usual).
     */
    case GROWTH = 'growth';

    /**
     * Personalized behavioral patterns (e.g., Based on your reading behavior).
     */
    case BEHAVIOR = 'behavior';

    /**
     * Chronological or event-driven context (e.g., Just arrived, After 30 days).
     */
    case TEMPORAL = 'temporal';

    /**
     * Unusual data spikes or standard deviation violations (e.g., Unusual amount of updates).
     */
    case ANOMALY = 'anomaly';

    /**
     * High-level system state neutrally reported (e.g., Everything is running smoothly).
     */
    case GENERIC = 'generic';

    /**
     * Determines if the type requires mathematical guards (baselines, history age).
     */
    public function requiresMathematicalGuard(): bool
    {
        return in_array($this, [self::GROWTH, self::ANOMALY]);
    }
}
