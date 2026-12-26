<?php

use App\Services\Parsers\DummyParser;
use App\Services\Parsers\ToxageekParser;

return [
    'driver' => env('PARSER_DRIVER', 'dummy'),

    'drivers' => [
        'toxageek' => ToxageekParser::class,
        'dummy' => DummyParser::class,
    ],
];
