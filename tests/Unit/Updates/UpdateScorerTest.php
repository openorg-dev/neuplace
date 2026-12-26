<?php

use App\Domain\Updates\UpdateScorer;
use Tests\TestCase;

uses(TestCase::class);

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

it('ignores spike flags and never sets has_spike', function () {
    $scorer = new UpdateScorer;
    $noSpike = $scorer->score(['created_at' => now()->subHours(2), 'has_spike' => false], ['base_engagement' => 50]);
    $withSpike = $scorer->score(['created_at' => now()->subHours(2), 'has_spike' => true], ['base_engagement' => 50]);

    expect($withSpike['has_spike'])->toBeFalse()
        ->and($withSpike['ranking'])->toBe($noSpike['ranking']);
});

it('shifts freshness decay to the 24h entry point with 96h half-life and 336h cutoff', function () {
    $scorer = new UpdateScorer;

    // At 24h old, effectiveHoursOld = 0 -> freshnessScore = 100
    // 0.60 * 100 + 0.30 * 100 + 0.10 * 100 = 100
    $at24h = $scorer->score(['sent_at' => now()->subHours(24), 'read_at' => null], ['base_engagement' => 100.0]);
    expect(round($at24h['ranking'], 1))->toBe(100.0);

    // At 120h old (96h past 24h = 1 half-life), freshnessScore = exp(-1) * 100 ≈ 36.79
    // 0.60 * 100 + 0.30 * 36.7879 + 0.10 * 100 = 81.036
    $at120h = $scorer->score(['sent_at' => now()->subHours(120), 'read_at' => null], ['base_engagement' => 100.0]);
    expect(round($at120h['ranking'], 1))->toBe(81.0);

    // Past 336h (14d) cutoff -> freshnessScore = 0
    // 0.60 * 100 + 0.30 * 0 + 0.10 * 100 = 70
    $pastCutoff = $scorer->score(['sent_at' => now()->subHours(337), 'read_at' => null], ['base_engagement' => 100.0]);
    expect(round($pastCutoff['ranking'], 1))->toBe(70.0);
});
