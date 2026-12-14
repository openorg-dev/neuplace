<?php

return array_values(array_filter([
    [
        'label' => 'Account',
        'items' => [
            ['id' => 'profile', 'label' => 'Profile'],
        ],
    ],
    [
        'label' => 'Workspace',
        'items' => [
            ['id' => 'integrations', 'label' => 'Integrations'],
            ['id' => 'retention', 'label' => 'Retention period'],
        ],
    ],
    [
        'label' => 'Preferences',
        'items' => array_values(array_filter([
            ['id' => 'appearance', 'label' => 'Appearance'],
            ['id' => 'content', 'label' => 'Content'],
            ['id' => 'aside', 'label' => 'Home'],
            config('neuplace.media_screen') ? ['id' => 'media-screen', 'label' => 'Media screen'] : null,
            ['id' => 'shortcuts', 'label' => 'Keyboard shortcuts'],
        ])),
    ],
    auth()->user()?->can('ce-admin') ? [
        'label' => 'System',
        'items' => [
            ['id' => 'ai', 'label' => 'AI'],
            ['id' => 'system', 'label' => 'Updates'],
        ],
    ] : null,
]));
