<?php

use App\Domain\Updates\SpotlightEngine;
use Tests\TestCase;

uses(TestCase::class);

describe('Early User Threshold', function () {
    it('applies lower threshold for users under 30 days', function () {
        $engine = app(SpotlightEngine::class);

        $item = fakeItemWithScore(45, hasSpike: false);
        expect(invokeResolveLabel($engine, $item, userAgeDays: 60))->toBeNull();

        expect(invokeResolveLabel($engine, $item, userAgeDays: 15))->toBe('worth_reading');
    });

    it('applies lower important threshold for early users', function () {
        $engine = app(SpotlightEngine::class);
        $item = fakeItemWithScore(58, hasSpike: false);

        expect(invokeResolveLabel($engine, $item, userAgeDays: 60))->not->toBe('important');

        expect(invokeResolveLabel($engine, $item, userAgeDays: 10))->toBe('important');
    });

    it('graduates to normal threshold on day 30', function () {
        $engine = app(SpotlightEngine::class);
        $item = fakeItemWithScore(45, hasSpike: false);

        expect(invokeResolveLabel($engine, $item, userAgeDays: 29))->toBe('worth_reading');

        expect(invokeResolveLabel($engine, $item, userAgeDays: 30))->toBeNull();
    });

    it('never returns spiking label regardless of has_spike or user age', function () {
        $engine = app(SpotlightEngine::class);
        $item = fakeItemWithScore(20, hasSpike: true);

        expect(invokeResolveLabel($engine, $item, userAgeDays: 60))->toBeNull();
        expect(invokeResolveLabel($engine, $item, userAgeDays: 5))->toBeNull();
    });

    it('uses normal threshold when userAgeDays defaults to 365', function () {
        $engine = app(SpotlightEngine::class);
        $item = fakeItemWithScore(45, hasSpike: false);

        expect(invokeResolveLabel($engine, $item))->toBeNull();
    });
});

// Helper:
function invokeResolveLabel($engine, $item, int $userAgeDays = 365): ?string
{
    $method = new \ReflectionMethod($engine, 'resolveLabel');
    $method->setAccessible(true);

    return $method->invoke($engine, $item, $userAgeDays);
}

function fakeItemWithScore(float $score, bool $hasSpike): object
{
    return (object) ['intelligence_score' => $score, 'label_score' => $score, 'has_spike' => $hasSpike];
}
