<?php

$isOwner = auth()->user()?->can('ce-admin');

return [
    [
        'label' => 'Workspace',
        'items' => array_values(array_filter([
            ['id' => 'profile', 'label' => 'Profile'],
            ['id' => 'integrations', 'label' => 'Integrations'],
            $isOwner ? ['id' => 'ai', 'label' => 'AI'] : null,
            ['id' => 'retention', 'label' => 'Retention period'],
            $isOwner ? ['id' => 'system', 'label' => 'Updates'] : null,
        ])),
    ],
    [
        'label' => 'Preferences',
        'items' => array_values(array_filter([
            ['id' => 'aside', 'label' => 'Home'],
            ['id' => 'content', 'label' => 'Reading'],
            config('neuplace.media_screen') ? ['id' => 'media-screen', 'label' => 'Media screen'] : null,
            ['id' => 'shortcuts', 'label' => 'Keyboard shortcuts'],
        ])),
    ],
];
