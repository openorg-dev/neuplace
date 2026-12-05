<?php

namespace App\Services;

use App\Contracts\HtmlParserInterface;
use Illuminate\Support\Facades\App;

class HtmlParser
{
    public static function make(): HtmlParserInterface
    {
        $drivers = config('parser.drivers');
        $driverKey = config('parser.driver');
        $driverClass = $drivers[$driverKey] ?? $drivers['dummy']; // fallback

        return App::make($driverClass);
    }
}
