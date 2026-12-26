<?php

declare(strict_types=1);

use App\Domain\Updates\BurstGrouper;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Once;

beforeEach(function (): void {
    Cache::flush();
    Once::flush();
});

/**
 * @param  list<int>  $readIds
 * @return array<string, mixed>
 */
function burstJourneyBurst(int $count, array $readIds = []): array
{
    $items = [];
    for ($i = 1; $i <= $count; $i++) {
        $id = 5000 + $i;
        $items[] = [
            'id' => $id,
            'source_id' => 77,
            'subject' => "Burst journey item {$i}",
            'sent_at' => now()->subMinutes($i * 5)->toIso8601String(),
            'read_at' => in_array($id, $readIds, true) ? now()->toIso8601String() : null,
        ];
    }

    return [
        'id' => "burst-journey-{$count}",
        'type' => 'burst',
        'count' => $count,
        'unread_count' => $count - count($readIds),
        'source' => ['id' => 77, 'name' => 'Burst Journey Source', 'domain' => 'burst-journey.example.com'],
        'items' => $items,
    ];
}

function burstJourneyRender(array $burst): string
{
    // Decoded so the Alpine items payload can be matched as plain JSON.
    return html_entity_decode(view('livewire.updates.partials.burst-group', [
        'burst' => $burst,
        'section' => 'all',
        'collectionItemType' => 'updates',
    ])->render(), ENT_QUOTES);
}

it('collapses a five item group to three, offers the rest, and survives a read plus reload', function (): void {
    $user = User::factory()->create();
    $this->actingAs($user);

    // Step 1: fresh group of five.
    $html = burstJourneyRender(burstJourneyBurst(5));

    // 3 rows are always rendered; items 4 and 5 sit in the collapsed (x-show="showAll") block.
    expect($html)
        ->toContain('Show 2 more')
        ->toContain('showAll: false')
        ->toContain('x-show="!showAll"');

    foreach (range(1, 5) as $i) {
        expect($html)->toContain("Burst journey item {$i}");
    }

    // The first three rows are outside the hidden block, the last two inside it.
    $hiddenAt = strpos($html, 'x-show="showAll"');
    expect($hiddenAt)->not->toBeFalse();
    foreach ([1, 2, 3] as $i) {
        expect(strpos($html, "Burst journey item {$i}"))->toBeLessThan($hiddenAt);
    }
    foreach ([4, 5] as $i) {
        expect(strpos($html, "Burst journey item {$i}"))->toBeGreaterThan($hiddenAt);
    }

    // Step 2: "Show more" is a plain client toggle that reveals the rest; it hides itself afterwards.
    expect($html)->toContain('x-on:click="showAll = true"');

    // Step 3: read one item, "reload" (render again from fresh data): same shape, one fewer unread.
    $reloaded = burstJourneyRender(burstJourneyBurst(5, [5002]));

    expect($reloaded)
        ->toContain('Show 2 more')
        ->toContain('x-show="!showAll"')
        ->toContain('showAll: false');   // reload always starts collapsed
    expect($reloaded)->toContain('"id":"5002","isRead":true');
    expect($reloaded)->toContain('"id":"5001","isRead":false');

    // Step 4: read an item that sits in the hidden part; the count of hidden rows does not change.
    $readHidden = burstJourneyRender(burstJourneyBurst(5, [5002, 5005]));
    expect($readHidden)
        ->toContain('Show 2 more')
        ->toContain('"id":"5005","isRead":true');

    // Step 5: undo - everything unread again gives back the first state.
    $undone = burstJourneyRender(burstJourneyBurst(5));
    expect($undone)->toContain('"id":"5002","isRead":false')->toContain('Show 2 more');
});

it('shows no "Show more" for groups of three or fewer', function (int $count): void {
    $user = User::factory()->create();
    $this->actingAs($user);

    $html = burstJourneyRender(burstJourneyBurst($count));

    foreach (range(1, $count) as $i) {
        expect($html)->toContain("Burst journey item {$i}");
    }

    expect($html)
        ->not->toContain('Show 0 more')
        ->not->toContain('x-show="!showAll"')
        ->not->toContain('x-show="showAll"');

    // Reading everything and reloading still never introduces a toggle.
    $allRead = burstJourneyRender(burstJourneyBurst($count, array_map(fn (int $i) => 5000 + $i, range(1, $count))));
    expect($allRead)->not->toContain('x-show="!showAll"')->not->toContain('more');
})->with([2, 3]);

it('sizes the toggle label by how many rows are hidden', function (int $count, int $hidden): void {
    $user = User::factory()->create();
    $this->actingAs($user);

    expect(burstJourneyRender(burstJourneyBurst($count)))->toContain("Show {$hidden} more");
})->with([[4, 1], [5, 2], [9, 6]]);

it('builds a group from the grouper whose rendering matches its size', function (): void {
    $user = User::factory()->create();
    $this->actingAs($user);

    $updates = collect(range(1, 5))->map(fn (int $i) => [
        'id' => 9000 + $i,
        'source_id' => 88,
        'source' => ['id' => 88, 'name' => 'Grouped Source'],
        'subject' => "Grouped item {$i}",
        'sent_at' => now()->startOfDay()->addHours(2)->addMinutes($i)->toIso8601String(),
        'read_at' => null,
    ]);

    $units = app(BurstGrouper::class)->process($updates);

    expect($units)->toHaveCount(1)
        ->and($units->first()['type'])->toBe('burst')
        ->and($units->first()['count'])->toBe(5);

    $html = burstJourneyRender($units->first());
    expect($html)->toContain('Show 2 more');
});
