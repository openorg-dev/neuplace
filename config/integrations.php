<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Integrations Configuration
    |--------------------------------------------------------------------------
    |
    | This file is for storing configuration values for different integration
    | providers (YouTube, Gmail, etc.) separated by their domains and processes.
    |
    */

    'sync' => [
        // Hours of inactivity before a start or page load triggers a catch-up sync
        'stale_after_hours' => 6,
    ],

    'youtube' => [
        'initialization' => [
            // The number of days within which a channel must have published a video
            // to be automatically marked as 'active' during the initial import.
            'active_window_days' => 1,
            // Queue for YouTube import task
            'queue' => 'high',
        ],

        'sync' => [
            // How often to sync new YouTube subscriptions (Cron expression)
            'schedule_cron' => '0 0 * * *', // Daily at midnight
            // Queue for YouTube background sync task
            'queue' => 'low',
        ],
    ],

    'gmail' => [
        'categories' => [
            'promotions' => true,
            'updates' => true,
            'social' => false,
        ],
        'initialization' => [
            // How many days of emails to fetch during the initial sync
            'active_window_days' => 1,
            // Queue for initial integration tasks
            'queue' => 'high',
        ],

        'sync' => [
            // How often to sync new emails (Cron expression)
            'schedule_cron' => '*/5 * * * *',
            // Queue for regular email sync tasks
            'queue' => 'gmail-sync',
        ],
    ],

    'rss' => [
        'sync' => [
            // How often to sync RSS feeds including YouTube (Cron expression)
            'schedule_cron' => '*/30 * * * *',
            // Queue for RSS feed synchronization tasks
            'queue' => 'rss-sync',
        ],
        'limits' => [
            'max_response_bytes' => 5 * 1024 * 1024,  // 5MB
            'max_items_per_feed' => 100,
            'request_timeout' => 30,                 // seconds
            'connect_timeout' => 10,                 // seconds
            'youtube_request_timeout' => 15,         // YouTube tarpit protection
            'youtube_connect_timeout' => 5,          // YouTube fast connect
            'max_sources_per_user' => (int) env('RSS_MAX_SOURCES_PER_USER', 1000),              // config recommendation from review
        ],
        'http' => [
            // Honest feed-reader User-Agent; some CDNs reject spoofed browser UAs with 403
            'user_agent' => 'Mozilla/5.0 (compatible; Neuplace/1.0; +https://neuplace.app)',
            // Tried once on 403 for sites that block non-browser clients
            'fallback_user_agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0.0.0 Safari/537.36',
        ],
    ],

];
