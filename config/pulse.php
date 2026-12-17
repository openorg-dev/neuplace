<?php

return [
    /*
  |--------------------------------------------------------------------------
  | Pulse Insight Providers
  |--------------------------------------------------------------------------
  |
  | Here you may register the providers that will be used by the PulseEngine
  | to generate insights for the user feed.
  |
  */
    'providers' => [
        \App\Services\Pulse\Providers\BurstActivityInsight::class,
        \App\Services\Pulse\Providers\PopularTodayInsight::class,
        \App\Services\Pulse\Providers\ComebackSourceInsight::class,
        \App\Services\Pulse\Providers\FirstPostTodayInsight::class,
        \App\Services\Pulse\Providers\OldSourceInsight::class,
        \App\Services\Pulse\Providers\ForgottenSavedInsight::class,
        \App\Services\Pulse\Providers\ConsistentSourceProvider::class,
        \App\Services\Pulse\Providers\MissedHighValueProvider::class,
        \App\Services\Pulse\Providers\EmergingSourceProvider::class,
        \App\Services\Pulse\Providers\NewSourceInsight::class,
        \App\Services\Pulse\Providers\GhostingSourceInsight::class,
        \App\Services\Pulse\Providers\ActiveReminderInsight::class,
        \App\Services\Pulse\Providers\UnreadOverloadInsight::class,
        \App\Services\Pulse\Providers\NewYouTubeChannelInsight::class,
    ],

    'youtube_new_channels' => [
        'cooldown_hours' => env('PULSE_YOUTUBE_COOLDOWN', 48),
        'enabled' => env('PULSE_YOUTUBE_ENABLED', true),
    ],

    /*
  |--------------------------------------------------------------------------
  | Cooldown Settings (Hours)
  |--------------------------------------------------------------------------
  |
  | Define the cooldown periods for different insight types.
  |
  */
    'cooldowns' => [
        'default' => 24,
        'burst_activity' => 12,
        'popular_today' => 24,
        'comeback_source' => 48,
        'first_post_today' => 24,
        'old_source' => 72,
        'consistent_source' => 48,
        'missed_high_value' => 48,
        'emerging_source' => 48,
        'new_source' => 24,
        'ghosting_source' => 4320,
        'active_reminder' => 720,
        'unread_overload' => 2880,
    ],

    /*
  |--------------------------------------------------------------------------
  | Insight Lifetime (Hours)
  |--------------------------------------------------------------------------
  |
  | Defines how long an unacted-upon insight remains visible in the dashboard.
  |
  */
    'lifetimes' => [
        'default' => 48,
        'read_grace_period_hours' => env('PULSE_READ_GRACE_PERIOD', 12),
        'max_read_items' => 5,
    ],

    /*
  | Hours the shown Pulse list is kept as a snapshot before it is rebuilt.
  */
    'snapshot_ttl_hours' => 6,

    'limits' => [
        'max_visible' => 4,
    ],

    /*
  |--------------------------------------------------------------------------
  | Debug Mode Settings
  |--------------------------------------------------------------------------
  |
  | When enabled, Pulse uses shorter TTLs and allows 'debug_' prefixed
  | insights to bypass all cooldown checks.
  |
  */
    'debug' => env('PULSE_DEBUG', false),

    'burst_threshold' => env('PULSE_BURST_THRESHOLD', 8),
    'ghosting_read_rate_threshold' => 0.10,
    'ghosting_min_emails' => 10,
    'ghosting_min_days' => 14,
    'overload_unread_threshold' => env('PULSE_OVERLOAD_THRESHOLD', 20),

    /*
  |--------------------------------------------------------------------------
  | Feed Icon Settings
  |--------------------------------------------------------------------------
  |
  | Define the icons for each insight type.
  |
  */
    'icons' => [
        'burst_activity' => 'lightning',
        'comeback_source' => 'clock',
        'consistent_source' => 'star-fill',
        'emerging_source' => 'trend-up-fill',
        'first_post_today' => 'coffee-fill',
        'forgotten_saved' => 'bookmark-simple-fill',
        'missed_high_value' => 'bell-ringing-fill',
        'old_source' => 'clock-counter-clockwise-fill',
        'popular_today' => 'trend-up-fill',
        'new_source' => 'sparkle',
        'ghosting_source' => 'ghost',
        'active_reminder' => 'alarm-fill',
        'unread_overload' => 'stack-fill',
    ],
];
