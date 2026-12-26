<?php

use App\Helpers\DateHelper;
use Illuminate\Support\Carbon;
use Tests\TestCase;

uses(TestCase::class);

it('formats recent times compactly', function (int $secondsAgo, string $expected) {
    $now = Carbon::parse('2026-09-19 12:00:00', 'UTC');

    expect(DateHelper::compactRelative($now->copy()->subSeconds($secondsAgo), 'UTC', $now))->toBe($expected);
})->with([
    'under a minute' => [59, 'now'],
    'one minute' => [60, '1m'],
    'minutes' => [59 * 60, '59m'],
    'one hour' => [3600, '1h'],
    'hours' => [9 * 3600 + 1800, '9h'],
    'one day' => [86400, '1d'],
    'six days' => [6 * 86400 + 3600, '6d'],
]);

it('switches to a date from a week old', function () {
    $now = Carbon::parse('2026-09-19 12:00:00', 'UTC');

    expect(DateHelper::compactRelative('2026-09-12 12:00:00', 'UTC', $now))->toBe('12 Sep')
        ->and(DateHelper::compactRelative('2025-12-30 09:00:00', 'UTC', $now))->toBe('30 Dec 2025');
});

it('uses the user timezone for the calendar date', function () {
    // 23:30 UTC on 31 Dec 2025 is already 1 Jan 2026 in Istanbul (UTC+3)
    $now = Carbon::parse('2026-03-01 12:00:00', 'UTC');

    expect(DateHelper::compactRelative('2025-12-31 23:30:00', 'Europe/Istanbul', $now))->toBe('1 Jan');
});

it('falls back to the app timezone when the user has none', function () {
    $now = Carbon::parse('2026-09-19 12:00:00', 'UTC');

    expect(DateHelper::compactRelative($now->copy()->subHours(9), null, $now))->toBe('9h');
});

it('treats future timestamps as now and missing ones as a dash', function () {
    $now = Carbon::parse('2026-09-19 12:00:00', 'UTC');

    expect(DateHelper::compactRelative($now->copy()->addMinutes(5), 'UTC', $now))->toBe('now')
        ->and(DateHelper::compactRelative(null))->toBe('—');
});
