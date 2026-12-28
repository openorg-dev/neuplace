<?php

$isOwner = auth()->user()?->can('ce-admin');

// One list, most-used first; account and installation pages sit at the end.
return [
    [
        'label' => 'Settings',
        'items' => array_values(array_filter([
            ['id' => 'aside', 'label' => 'Home'],
            ['id' => 'content', 'label' => 'Reading'],
            config('neuplace.media_screen') ? ['id' => 'media-screen', 'label' => 'Media screen'] : null,
            ['id' => 'integrations', 'label' => 'Integrations'],
            ['id' => 'retention', 'label' => 'Retention period'],
            ['id' => 'shortcuts', 'label' => 'Keyboard shortcuts'],
            ['id' => 'profile', 'label' => 'Profile'],
            $isOwner ? ['id' => 'system', 'label' => 'System'] : null,
        ])),
    ],
];
