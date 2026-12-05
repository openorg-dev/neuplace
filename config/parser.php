<?php

return [
    'driver' => env('PARSER_DRIVER', 'dummy'),

    'drivers' => [
        'toxageek' => \App\Services\Parsers\ToxageekParser::class,
        'dummy' => \App\Services\Parsers\DummyParser::class,
    ],
];
