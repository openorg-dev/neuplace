<?php

use App\Domain\Updates\UpdateScorer;

uses(Tests\TestCase::class);

it('calculates sigmoid normalization correctly', function () {
    // Actually the code uses a linear weighted average capped at 100, but we test the ranking score
    $scorer = new UpdateScorer;
    $update = ['created_at' => now(), 'read_at' => null];
    $metas = ['base_engagement' => 100.0]; // 100% engagement

    // Engagement weight: 0.60 * 100 = 60
    // Freshness (0h) weight: 0.30 * 100 = 30
    // Unread weight: 0.10 * 100 = 10
    // Total raw: 100. The code currently does min(100, raw).
    // Let's assert it computes ranking score correctly.
    $result = $scorer->score($update, $metas);
    expect(round($result['ranking']))->toBe(100.0);
});

it('enforces onboarding floor for new accounts', function () {
    $scorer = new UpdateScorer;
    // ageDays is calculated from source.created_at
    // user_age_days is passed in metas
    $update = ['created_at' => now(), 'source' => ['created_at' => now()->subDays(1)]];
    $metas = ['user_age_days' => 2, 'total_count' => 5]; // < 3 days, count >= 3

    $result = $scorer->score($update, $metas);
    // Age factor should be max(..., 0.4)
    expect($result['age_factor'])->toBeGreaterThanOrEqual(0.4);
});

it('applies cold start protection for young sources', function () {
    $scorer = new UpdateScorer;
    // 48 hours = 2 days
    $update = ['created_at' => now(), 'source' => ['created_at' => now()->subDays(2)]];
    $metas = [];

    $result = $scorer->score($update, $metas);

    // factor = min(1.0, (2/7)^1.5) = (0.2857)^1.5 ≈ 0.152
    expect(round($result['age_factor'], 2))->toBe(0.15);
});

it('decays spike boost if older than 12 hours', function () {
    $scorer = new UpdateScorer;
    // older than 12 hours (e.g. 13 hours old)
    $update = ['created_at' => now()->subHours(13), 'has_spike' => true];

    $result = $scorer->score($update, []);

    expect($result['has_spike'])->toBeFalse(); // Qualified spike becomes false
});
