<?php

namespace App\Providers;

use App\Contracts\InitializationServiceInterface;
use Illuminate\Support\ServiceProvider;

class InitializationServiceProvider extends ServiceProvider
{
    public function register()
    {
        $cfg = config('initialization');
        $driver = $cfg['drivers'][$cfg['driver']] ?? $cfg['drivers']['default'];

        $this->app->singleton(InitializationServiceInterface::class, $driver);
    }

    public function boot()
    {
        //
    }
}
