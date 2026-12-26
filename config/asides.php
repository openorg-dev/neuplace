<?php

return [
    // "Add topic widget" (Settings → Home). Off for now; existing custom widgets keep working.
    'custom_topic_widget_enabled' => false,

    // Pin in Favorites (Pinned group and the Pin/Unpin menu item). Off for now; pins are kept in the data.
    'pinning_enabled' => false,

    /*
    |--------------------------------------------------------------------------
    | Aside & Home Widget Registry
    |--------------------------------------------------------------------------
    |
    | Single template registry for persistent desktop asides and the Home
    | ('recent') aside widget catalog. Pure PHP array (no closures) so
    | `php artisan config:cache` works in production.
    |
    */

    // Main list contexts that suppress any lower aside when opened without a source detail layer.
    'suppressed_contexts' => [
        'updates',
        'sources',
        'search',
        'history',
        'saved',
        'unread',
        'recently-read',
        'trash',
        'topics',
        'discoveries',
        'watchlist',
    ],

    // Order = JS activeAside priority and Blade shell render order.
    'asides' => [
        'recent' => [
            'id' => 'recent',
            'context' => 'updates',
            'match' => 'root',
            'heading' => null,
            'label' => 'Updates navigation',
            'hide_when_empty' => true,
            'component' => 'aside.home',
            'props' => [],
        ],
        'favorites' => [
            'id' => 'favorites',
            'context' => 'favorites',
            'match' => 'layer',
            'heading' => 'Favorites',
            'icon' => 'phosphor-star-fill',
            'label' => null,
            'hide_when_empty' => true,
            'component' => 'sources.favorites',
            'props' => [],
        ],
        'watchlist' => [
            'id' => 'watchlist',
            'context' => 'watchlist',
            'match' => 'layer',
            'heading' => 'Watchlist',
            'icon' => 'phosphor-eye-fill',
            'label' => null,
            'hide_when_empty' => true,
            'component' => 'sources.favorites',
            'props' => ['sourceType' => 'watchlist'],
        ],
        // Lists the sources of the open topic page; `requires` = the layer must carry a topic key.
        'topic' => [
            'id' => 'topic',
            'context' => 'topics',
            'match' => 'layer',
            'heading' => 'Sources',
            'icon' => 'phosphor-database-fill',
            'label' => null,
            'hide_when_empty' => true,
            'requires' => 'topic',
            'component' => 'topics.source-list',
            'props' => [],
        ],
        'settings' => [
            'id' => 'settings',
            'context' => 'settings',
            'match' => 'layer',
            'heading' => 'Settings',
            'icon' => 'phosphor-gear-six-fill',
            'label' => 'Settings sections',
            'hide_when_empty' => false,
            'component' => null,
            'props' => [],
        ],
    ],

    // Home ('recent') aside widget catalog; array order = default order.
    'widgets' => [
        'top_topics' => [
            'component' => 'topics.active',
            'heading' => 'Top topics',
            'icon' => 'phosphor-tag-fill',
            'description' => 'Most active topics this week.',
            'requires_auto_tagging' => true,
            'customizable' => false,
            'default' => true,
        ],
        'recent' => [
            'component' => 'sources.recent',
            'heading' => 'Recent',
            'icon' => 'phosphor-list-fill',
            'description' => 'Sources you read recently.',
            'requires_auto_tagging' => false,
            'customizable' => false,
            'default' => true,
        ],
        'topics' => [
            'component' => 'topics.custom',
            'heading' => 'Topics',
            'icon' => 'phosphor-tag-fill',
            'settings_label' => 'Custom topics',
            'description' => null,
            'requires_auto_tagging' => true,
            'customizable' => true,
            'default' => false,
        ],
    ],
];
