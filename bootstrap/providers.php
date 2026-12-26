<?php

use App\Providers\AppServiceProvider;
use App\Providers\HorizonServiceProvider;
use App\Providers\InitializationServiceProvider;
use App\Providers\VoltServiceProvider;

return array_values(array_filter([
    AppServiceProvider::class,
    HorizonServiceProvider::class,
    InitializationServiceProvider::class,
    VoltServiceProvider::class,
]));
