<?php

use App\Recon\Modules\PulseModule;
use App\Recon\Modules\RelatedSourcesModule;
use App\Recon\Modules\SourceSpotlightModule;

return [
    /*
    |--------------------------------------------------------------------------
    | Recon Engine — Module Registry
    |--------------------------------------------------------------------------
    |
    | Each registered module:
    |   'enabled' => false skips the module in ReconEngine.
    |   'class'   => ReconModule implementation.
    |
    */
    'modules' => [
        'pulse' => [
            'enabled' => true,
            'class' => PulseModule::class,
        ],
        // Runs on a single source page only; produces no signals without ReconContext::$focusSourceId.
        'related-sources' => [
            'enabled' => env('RECON_RELATED_SOURCES_ENABLED', true),
            'class' => RelatedSourcesModule::class,
            'limit' => env('RECON_RELATED_SOURCES_LIMIT', 5),
        ],
        'source-spotlight' => [
            'enabled' => env('RECON_SOURCE_SPOTLIGHT_ENABLED', true),
            'class' => SourceSpotlightModule::class,
            'limit' => env('RECON_SOURCE_SPOTLIGHT_LIMIT', 4),
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Debug Mode
    |--------------------------------------------------------------------------
    |
    | RECON_DEBUG=true increases ReconEngine log verbosity without affecting
    | individual module debug flags (e.g. PULSE_DEBUG).
    |
    */
    'debug' => env('RECON_DEBUG', false),
];
