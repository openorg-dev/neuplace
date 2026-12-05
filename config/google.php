<?php

return [
    'client_id' => env('GOOGLE_CLIENT_ID'),
    'client_secret' => env('GOOGLE_CLIENT_SECRET'),
    'redirect_uri' => env('GOOGLE_REDIRECT_URI'),
    'token_key' => env('GOOGLE_TOKEN_KEY'),
    'basic_scopes' => [
        'https://www.googleapis.com/auth/gmail.readonly',
    ],
    'youtube_scopes' => [
        'https://www.googleapis.com/auth/youtube.readonly',
    ],
];
