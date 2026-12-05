<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Cache Versioning
    |--------------------------------------------------------------------------
    */
    'cache_version' => env('SPOTLIGHT_CACHE_VERSION', 6),

    /*
    |--------------------------------------------------------------------------
    | Polling Interval (seconds)
    |--------------------------------------------------------------------------
    */
    'polling_interval' => env('SPOTLIGHT_POLLING', 60),

    /*
    |--------------------------------------------------------------------------
    | Learning Period (days)
    |--------------------------------------------------------------------------
    | Spotlight and Pulse stay quiet for this long after Gmail is first
    | connected. On day one every source is "brand new" and the imported
    | history reads as sources "coming back", so early signals are noise.
    */
    'learning_days' => env('SPOTLIGHT_LEARNING_DAYS', 3),

    /*
    |--------------------------------------------------------------------------
    | Dynamic Limits
    | unread_count <= threshold → limit
    |--------------------------------------------------------------------------
    */
    'limits' => [
        'default' => 6,
        'thresholds' => [
            14 => 0,   // < 15 unread -> hide spotlight (avoids Today duplication)
            30 => 2,
            50 => 3,
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Alert Spotlight
    |--------------------------------------------------------------------------
    |
    | Configuration for the user-defined Spotlight Alerts (Yellow Cards).
    |
    */
    'alerts' => [
        'expiry_hours' => 36,       // How long an alert remains active in Spotlight
        'default_type' => 'NEW_UPDATE',
    ],

    /*
    |--------------------------------------------------------------------------
    | Engine Guardrails
    |--------------------------------------------------------------------------
    |
    | Constraints applied during the Spotlight generation phase to ensure
    | diversity and stability.
    |
    */
    'guardrails' => [
        'diversity_max_per_source' => 3,     // Max items from a single source
        'onboarding_delay_hours' => 24,      // Exclude new sources < 24h old
        'cache_duration_hours' => 6,         // How long to cache the spotlight snapshot
    ],

    /*
    |--------------------------------------------------------------------------
    | Scoring Weights & Decay
    |--------------------------------------------------------------------------
    |
    | Multipliers and thresholds used by UpdateScorer to calculate the final
    | intelligence score (0-100) and label eligibility.
    |
    */
    'scoring' => [
        'weights' => [
            'engagement' => 0.60,
            'freshness' => 0.30,
            'unread' => 0.10,
        ],
        'bonuses' => [
            'discovery' => 15, // Bonus for sources < 7 days old
            'spike' => 10,     // Bonus for qualified spikes
        ],
        'decay' => [
            'cutoff_hours' => 168,      // Items older than this get 0 freshness score
            'half_life_hours' => 48,    // Exponential decay half-life
            'spike_validity_hours' => 12, // How long a spike bonus remains valid
        ],
        'thresholds' => [
            // Normal user (≥ early_user_days)
            'important' => env('SPOTLIGHT_THRESHOLD_IMPORTANT', 70),
            'worth_reading' => env('SPOTLIGHT_THRESHOLD_WORTH_READING', 65),
            // Early user (< early_user_days)
            'early_user_days' => env('SPOTLIGHT_EARLY_USER_DAYS', 30),
            'important_early' => env('SPOTLIGHT_THRESHOLD_IMPORTANT_EARLY', 55),
            'worth_reading_early' => env('SPOTLIGHT_THRESHOLD_WORTH_READING_EARLY', 35),
        ],
    ],
];
