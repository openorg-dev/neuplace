<?php

namespace App\Helpers;

use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;

class DateHelper
{
    /**
     * Compact relative time for tight (mobile) layouts: "now", "9m", "9h", "2d",
     * then a plain date ("12 Sep", or "12 Sep 2025" for another year).
     *
     * Past a week a date reads clearer than "1w" / "1mo". A timestamp in the
     * future (clock skew) is treated as "now".
     */
    public static function compactRelative(CarbonInterface|string|null $time, ?string $timezone = null, ?CarbonInterface $now = null): string
    {
        if ($time === null || $time === '') {
            return '—';
        }

        $timezone = $timezone ?: config('app.timezone');
        $time = Carbon::parse($time)->timezone($timezone);
        $now = ($now ? Carbon::instance($now) : Carbon::now())->timezone($timezone);

        $seconds = $now->getTimestamp() - $time->getTimestamp();

        return match (true) {
            $seconds < 60 => 'now',
            $seconds < 3600 => intdiv($seconds, 60).'m',
            $seconds < 86400 => intdiv($seconds, 3600).'h',
            $seconds < 7 * 86400 => intdiv($seconds, 86400).'d',
            $time->year === $now->year => $time->format('j M'),
            default => $time->format('j M Y'),
        };
    }
}
