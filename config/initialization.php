<?php

return [
    'driver' => env('INITIALIZATION_DRIVER', 'default'),

    'drivers' => [
        'default' => \App\Services\DefaultInitializationService::class,
        // 'optimized' => \App\Services\OptimizedInitializationService::class,
        // 'gmail'   => \App\Services\GmailInitializationService::class,
    ],
];

// return [
//     'driver' => env('INITIALIZATION_DRIVER','default'),
//     'drivers' => [
//         'default'   => App\Services\DefaultInitializationService::class,
//         'optimized' => App\Services\OptimizedInitializationService::class,
//     ],
// ];
