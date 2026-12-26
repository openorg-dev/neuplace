<?php

use App\Domain\Updates\UpdateGrouper;
use Tests\TestCase;

uses(TestCase::class);

it('puts in hot updates if label score is 65 or higher', function () {
    $grouper = new UpdateGrouper;
    $updates = collect([
        (object) [
            'id' => 1,
            'intelligence_score_data' => [
                'label' => 66,
                'total_count' => 6, // > 5
                'source_age_hours' => 24, // > 12
            ],
        ],
    ]);

    $groups = $grouper->group($updates);
    expect($groups['hot']->pluck('id')->contains(1))->toBeTrue();
});

it('puts in hot updates if qualified spike', function () {
    $grouper = new UpdateGrouper;
    $updates = collect([
        (object) [
            'id' => 1,
            'intelligence_score_data' => [
                'label' => 59, // >= 58
                'engagement' => 46, // >= 45
                'has_spike' => true,
                'total_count' => 6,
                'source_age_hours' => 14,
            ],
        ],
    ]);

    $groups = $grouper->group($updates);
    expect($groups['hot']->pluck('id')->contains(1))->toBeTrue();
});

it('promotes early signals to hot if hot is empty', function () {
    $grouper = new UpdateGrouper;
    $updates = collect([
        (object) [
            'id' => 1,
            'intelligence_score_data' => [
                'label' => 45, // >= 40
                'total_count' => 4, // >= 3
                'source_age_hours' => 24,
            ],
        ],
        (object) [
            'id' => 2,
            'intelligence_score_data' => [
                'label' => 42,
                'total_count' => 3,
                'source_age_hours' => 24,
            ],
        ],
        (object) [
            'id' => 3, // Should not be promoted because max 2
            'intelligence_score_data' => [
                'label' => 41,
                'total_count' => 3,
                'source_age_hours' => 24,
            ],
        ],
    ]);

    $groups = $grouper->group($updates);
    expect($groups['hot']->count())->toBe(2);
    expect($groups['hot']->pluck('id')->toArray())->toEqual([1, 2]);
});

it('puts in worth reading if score >= 40', function () {
    $grouper = new UpdateGrouper;
    $updates = collect([
        (object) [
            'id' => 1,
            'intelligence_score_data' => [
                'label' => 41,
                'total_count' => 2, // Fails Hot Gates
                'source_age_hours' => 24,
            ],
        ],
    ]);

    $groups = $grouper->group($updates);
    expect($groups['worth_reading']->pluck('id')->contains(1))->toBeTrue();
});

it('relaxes worth reading threshold to 35 for new users with good read rate', function () {
    $grouper = new UpdateGrouper;
    $updates = collect([
        (object) [
            'id' => 1,
            'intelligence_score_data' => [
                'label' => 36,
                'total_count' => 2,
                'source_age_hours' => 24,
                'user_age_days' => 2, // < 3
                'read_rate' => 0.25, // >= 0.2
            ],
        ],
    ]);

    $groups = $grouper->group($updates);
    expect($groups['worth_reading']->pluck('id')->contains(1))->toBeTrue();
});
