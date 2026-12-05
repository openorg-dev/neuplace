<?php

use App\Domain\Updates\BurstGrouper;

function burstItem(int $id, string $sentAt, bool $isNew = false): array
{
    return array_filter([
        'id' => $id,
        'source_id' => 7,
        'sent_at' => $sentAt,
        'intelligence_score' => $id,
        'is_new' => $isNew ?: null,
    ], fn ($value) => $value !== null);
}

it('marks a burst as new when one of its items came from loadMore', function () {
    $result = (new BurstGrouper)->process(collect([
        burstItem(1, '2026-11-14 10:00:00'),
        burstItem(2, '2026-11-14 10:30:00', isNew: true),
    ]));

    expect($result)->toHaveCount(1)
        ->and($result->first()['type'])->toBe('burst')
        ->and($result->first()['is_new'])->toBeTrue();
});

it('does not mark a burst as new when none of its items is new', function () {
    $result = (new BurstGrouper)->process(collect([
        burstItem(1, '2026-11-14 10:00:00'),
        burstItem(2, '2026-11-14 10:30:00'),
    ]));

    expect($result->first()['is_new'])->toBeFalse();
});
