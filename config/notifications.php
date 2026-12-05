<?php

return [
    /*
  |--------------------------------------------------------------------------
  | Notification UI Mapping
  |--------------------------------------------------------------------------
  |
  | This configuration maps domain.event notification types to UI styles
  | and icons. The resolution order is:
  | 1. Exact match (e.g., 'sync.completed')
  | 2. Domain wildcard (e.g., 'system_health.*')
  | 3. Default fallback ('default')
  |
  */

    'ui_mapping' => [
        // State Wildcards (Universal styles)
        '*.completed' => [
            'style' => 'success',
            'icon' => 'check-circle-fill',
        ],
        '*.failed' => [
            'style' => 'danger',
            'icon' => 'warning-circle-fill',
        ],
        '*.rate_limited' => [
            'style' => 'warning',
            'icon' => 'clock-fill',
        ],
        // Action required events
        '*.action_required' => [
            'style' => 'warning',
            'icon' => 'info-fill',
        ],

        // Circuit Breaker: provider outages and dead feeds
        'source.provider.outage.started' => [
            'style' => 'warning',
            'icon' => 'warning-fill',
        ],
        'source.provider.outage.resolved' => [
            'style' => 'success',
            'icon' => 'check-circle-fill',
        ],
        'source.feed.inactive' => [
            'style' => 'warning',
            'icon' => 'warning-fill',
        ],

        // 'source.discovered' => [
        //   'style' => 'info',
        //   'icon' => 'sparkle-fill',
        // ],

        // Example of how to override the universal *.completed styling
        // 'source.favorite.completed' => [
        //   'style' => 'success',
        //   'icon' => 'heart-fill',
        // ],

        // Integration events (Google, Slack, etc.)
        'integration.gmail.connected.completed' => [
            'style' => 'success',
            'icon' => 'check-circle-fill',
        ],
        'integration.youtube.connected.completed' => [
            'style' => 'success',
            'icon' => 'check-circle-fill',
        ],
        'integration.youtube.import.completed' => [
            'style' => 'success',
            'icon' => 'check-circle-fill',
        ],
        'integration.*' => [
            'style' => 'danger',
            'icon' => 'warning-fill',
        ],

        // System Health events (Wildcard support)
        // NOTE: Currently all system_health events are dismissible. In the future,
        // this can be categorized (e.g., 'system_health.critical' vs 'system_health.info')
        // to enforce non-dismissible behavior for critical alerts via NotificationService.
        'system.ce_update_available' => [
            'style' => 'info',
            'icon' => 'arrow-circle-up-fill',
        ],

        'system_health.*' => [
            'style' => 'info',
            'icon' => 'info-fill',
        ],

        // Welcome notification
        'auth.welcome' => [
            'style' => 'info',
            'icon' => 'sparkle-fill', // Or hand-waving-fill, let's use sparkle-fill
        ],

        // Default fallback for any other type
        'default' => [
            'style' => 'info',
            'icon' => 'info-fill',
        ],

        // Pulse Insights (Tier 2 - Non-DB)
        // 'top_sender' => ['icon' => 'rocket-fill'],
        // 'inactive' => ['icon' => 'clock-afternoon-fill'],
        // 'loyal_fan' => ['icon' => 'heart-fill'],
        // 'oldest_friend' => ['icon' => 'cake-fill'],
        // 'weekly_volume' => ['icon' => 'envelope-fill'],
    ],

    /*
  |--------------------------------------------------------------------------
  | Notification Categories (Legacy support or categorization)
  |--------------------------------------------------------------------------
  */
    'categories' => [
        'source_discovery' => [
            'type_prefix' => 'source.',
            'lifetime' => 48, // hours
        ],
        'system' => [
            'type_prefix' => 'system_health.',
            'lifetime' => 24, // hours
        ],
        'update' => [
            'type_prefix' => 'sync.',
            'lifetime' => 72, // hours
        ],
    ],
];
