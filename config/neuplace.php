<?php

$ceAllowedEmails = array_values(array_filter(array_map(
    static fn (string $email): string => mb_strtolower(trim($email)),
    explode(',', (string) env('CE_ALLOWED_EMAILS', '')),
)));

return [
    'trusted_proxies' => env('TRUSTED_PROXIES', '10.0.0.0/8,172.16.0.0/12'),

    // Shelved for now. The code and its tests stay; this brings the whole feature back.
    'media_screen' => (bool) env('MEDIA_SCREEN_ENABLED', false),

    'mcp' => (bool) env('NEUPLACE_MCP', true),

    'ce' => [
        'allowed_emails' => $ceAllowedEmails,
        'owner_email' => $ceAllowedEmails[0] ?? null,
        'version_url' => env('CE_VERSION_URL', 'https://neuplace.app/ce/latest.json'),
        'image' => env('NEUPLACE_IMAGE', 'ghcr.io/openorg-dev/neuplace-ce'),
        'updater_disk' => 'updater_requests',
    ],
];
