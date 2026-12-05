<?php

return array_values(array_filter([
    App\Providers\AppServiceProvider::class,
    App\Providers\HorizonServiceProvider::class,
    App\Providers\InitializationServiceProvider::class,
    App\Providers\VoltServiceProvider::class,
]));
