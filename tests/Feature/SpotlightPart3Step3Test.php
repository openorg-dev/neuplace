<?php

declare(strict_types=1);

use App\Cache\SpotlightSnapshotCache;
use App\Domain\Updates\SpotlightEngine;
use App\Domain\Updates\UpdateScorer;
use App\Enums\SourceType;
use App\Livewire\GlobalDisableHandler;
use App\Livewire\GlobalMarkReadHandler;
use App\Livewire\UserUpdates;
use App\Models\ExtractedEmail;
use App\Models\PulseEvent;
use App\Models\Source;
use App\Models\User;
use App\Models\UserSourceSetting;
use Illuminate\Support\Facades\Cache;
use Livewire\Livewire;

beforeEach(function () {
    Cache::flush();
});

it('stays empty without 30-day refill after emptying Spotlight via disable, less, or bulk-read, and applyPendingItems does not clear empty cache', function () {
    $user = User::factory()->create([
        'created_at' => now()->subDays(60),
        'preferences' => [
            'has_seen_disable_modal' => true,
            'home_feed' => ['pulse' => false, 'spotlight' => true],
        ],
    ]);
    $this->actingAs($user);

    $sourceA = Source::factory()->create(['source_type' => SourceType::Email, 'created_at' => now()->subDays(10)]);
    $sourceB = Source::factory()->create(['source_type' => SourceType::Email, 'created_at' => now()->subDays(10)]);
    $sourceC = Source::factory()->create(['source_type' => SourceType::Email, 'created_at' => now()->subDays(10)]);
    $sourceD = Source::factory()->create(['source_type' => SourceType::Email, 'created_at' => now()->subDays(10)]);
    $backfillSource = Source::factory()->create(['source_type' => SourceType::Email, 'created_at' => now()->subDays(10)]);

    foreach ([$sourceA, $sourceB, $sourceC, $sourceD, $backfillSource] as $src) {
        UserSourceSetting::factory()->create([
            'user_id' => $user->id,
            'source_id' => $src->id,
            'status' => 'active',
            'created_at' => now()->subDays(10),
        ]);
    }

    $emailA = ExtractedEmail::factory()->create([
        'user_id' => $user->id,
        'source_id' => $sourceA->id,
        'subject' => 'Spotlight A',
        'sent_at' => now()->subHours(25),
        'read_at' => null,
    ]);
    $emailB = ExtractedEmail::factory()->create([
        'user_id' => $user->id,
        'source_id' => $sourceB->id,
        'subject' => 'Spotlight B',
        'sent_at' => now()->subHours(26),
        'read_at' => null,
    ]);
    $emailC = ExtractedEmail::factory()->create([
        'user_id' => $user->id,
        'source_id' => $sourceC->id,
        'subject' => 'Spotlight C',
        'sent_at' => now()->subHours(27),
        'read_at' => null,
    ]);
    $emailD = ExtractedEmail::factory()->create([
        'user_id' => $user->id,
        'source_id' => $sourceD->id,
        'subject' => 'Spotlight D',
        'sent_at' => now()->subHours(28),
        'read_at' => null,
    ]);

    // Older eligible unread emails that would appear if Spotlight refilled from 30-day pool.
    // Keep total unread > 14 so Spotlight is active.
    for ($i = 0; $i < 15; $i++) {
        ExtractedEmail::factory()->create([
            'user_id' => $user->id,
            'source_id' => $backfillSource->id,
            'subject' => "Backfill Candidate {$i}",
            'sent_at' => now()->subDays(15)->subMinutes($i),
            'read_at' => null,
        ]);
    }

    $scorerMock = Mockery::mock(UpdateScorer::class);
    $scorerMock->shouldReceive('score')->andReturnUsing(function ($item) use ($backfillSource) {
        $score = $item->source_id === $backfillSource->id ? 70 : 95;

        return [
            'ranking' => $score,
            'label' => $score,
            'has_spike' => false,
            'source_age_hours' => 240,
        ];
    });
    app()->instance(UpdateScorer::class, $scorerMock);

    $engine = app(SpotlightEngine::class);
    $initial = $engine->spotlight($user->id);
    expect($initial['ids'])->toBe([$emailA->id, $emailB->id, $emailC->id, $emailD->id]);

    // 1. Disable source A & D, 2. Less source B, 3. Bulk-read source C
    Livewire::test(GlobalDisableHandler::class)->dispatch('toggle-disable', sourceId: $sourceA->id);
    Livewire::test(GlobalDisableHandler::class)->dispatch('toggle-disable', sourceId: $sourceD->id);
    Livewire::test(UserUpdates::class)->call('lessFromSource', $sourceB->id);
    Livewire::test(GlobalMarkReadHandler::class)->call('markAsRead', $sourceC->id);

    // Snapshot cache must still exist (not wiped for 30-day refill)
    expect(SpotlightSnapshotCache::get($user->id))->not->toBeNull();

    // Next load cleans disabled/penalized/bulk-read items and stays empty without refilling
    $afterEmpty = $engine->spotlight($user->id);
    expect($afterEmpty['items'])->toBe([])
        ->and($afterEmpty['ids'])->toBe([]);

    // Calling applyPendingItems when pending_items is empty must NOT clear the empty snapshot
    $engine->applyPendingItems($user->id);
    expect(SpotlightSnapshotCache::get($user->id))->not->toBeNull()
        ->and(SpotlightSnapshotCache::get($user->id)['items'])->toBe([]);
});

it('cleans partial bulk-read burst sub-items via map->filter, keeps active PulseEvent read items, and handles empty-ids items_read in burst-group', function () {
    $user = User::factory()->create(['created_at' => now()->subDays(60)]);
    $this->actingAs($user);

    $burstSource = Source::factory()->create(['source_type' => SourceType::Email, 'created_at' => now()->subDays(10)]);
    $pulseSource = Source::factory()->create(['source_type' => SourceType::Email, 'created_at' => now()->subDays(10)]);

    UserSourceSetting::factory()->create(['user_id' => $user->id, 'source_id' => $burstSource->id, 'status' => 'active']);
    UserSourceSetting::factory()->create(['user_id' => $user->id, 'source_id' => $pulseSource->id, 'status' => 'active']);

    $burstEmail1 = ExtractedEmail::factory()->create([
        'user_id' => $user->id,
        'source_id' => $burstSource->id,
        'subject' => 'Burst Read One',
        'sent_at' => now()->subMinutes(20),
        'read_at' => now()->subMinute(),
    ]);
    $burstEmail2 = ExtractedEmail::factory()->create([
        'user_id' => $user->id,
        'source_id' => $burstSource->id,
        'subject' => 'Burst Unread Two',
        'sent_at' => now()->subMinutes(10),
        'read_at' => null,
    ]);
    $pulseReadEmail = ExtractedEmail::factory()->create([
        'user_id' => $user->id,
        'source_id' => $pulseSource->id,
        'subject' => 'Pulse Active Read',
        'sent_at' => now()->subMinutes(15),
        'read_at' => now()->subMinute(),
    ]);

    PulseEvent::create([
        'user_id' => $user->id,
        'insight_key' => 'burst_activity',
        'source_id' => $pulseSource->id,
        'status' => 'unread',
        'shown_at' => now()->subHour(),
        'payload' => [],
    ]);

    SpotlightSnapshotCache::put($user->id, [
        'items' => [
            [
                'id' => 'burst-1',
                'type' => 'burst',
                'count' => 2,
                'unread_count' => 2,
                'source' => ['id' => $burstSource->id, 'name' => 'Burst'],
                'items' => [
                    ['id' => $burstEmail1->id, 'source_id' => $burstSource->id, 'read_at' => null],
                    ['id' => $burstEmail2->id, 'source_id' => $burstSource->id, 'read_at' => null],
                ],
            ],
            [
                'id' => $pulseReadEmail->id,
                'type' => 'update',
                'source_id' => $pulseSource->id,
                'read_at' => $pulseReadEmail->read_at->toIso8601String(),
            ],
        ],
        'ids' => [$burstEmail1->id, $burstEmail2->id, $pulseReadEmail->id],
        'generated_at' => now()->subMinutes(30)->toIso8601String(),
    ]);

    $result = app(SpotlightEngine::class)->spotlight($user->id);

    expect($result['items'])->toHaveCount(2)
        ->and($result['items'][0]['count'])->toBe(1)
        ->and($result['items'][0]['unread_count'])->toBe(1)
        ->and($result['items'][0]['items'][0]['id'])->toBe($burstEmail2->id)
        ->and($result['items'][1]['id'])->toBe($pulseReadEmail->id);

    $burstHtml = view('livewire.updates.partials.burst-group', [
        'burst' => $result['items'][0],
        'section' => 'spotlight',
        'collectionItemType' => 'updates',
        'previewLastUpdate' => true,
    ])->render();

    expect($burstHtml)
        ->toContain("context: 'updates'")
        ->toContain("eventName === 'list_status_changed'")
        ->toContain('data?.type && String(data.type) === this.context');
});

it('persists empty snapshot, keeps worth_reading pending items across two polls with hide_empty_spotlight banner visible, and refreshes only new item', function () {
    $user = User::factory()->create([
        'created_at' => now()->subDays(60),
        'preferences' => [
            'home_feed' => ['pulse' => false, 'spotlight' => true],
            'dashboard' => ['hide_empty_spotlight' => true],
        ],
    ]);
    $this->actingAs($user);

    $source = Source::factory()->create([
        'source_name' => 'Pending Source',
        'source_type' => SourceType::Email,
        'created_at' => now()->subDays(10),
    ]);
    UserSourceSetting::factory()->create([
        'user_id' => $user->id,
        'source_id' => $source->id,
        'status' => 'active',
        'created_at' => now()->subDays(10),
    ]);

    // An old read email (not eligible initially) so Spotlight starts empty and persists empty snapshot.
    ExtractedEmail::factory()->create([
        'user_id' => $user->id,
        'source_id' => $source->id,
        'subject' => 'Old Read Email',
        'sent_at' => now()->subDays(10),
        'read_at' => now()->subDays(9),
    ]);

    $engine = app(SpotlightEngine::class);
    $initial = $engine->spotlight($user->id);
    expect($initial['items'])->toBe([])
        ->and(SpotlightSnapshotCache::get($user->id))->not->toBeNull();

    // New worth_reading item arrives by crossing the 24h boundary (score 66)
    $newEmail = ExtractedEmail::factory()->create([
        'user_id' => $user->id,
        'source_id' => $source->id,
        'subject' => 'Worth Reading Pending Item',
        'sent_at' => now()->subHours(24)->addSeconds(30),
        'read_at' => null,
    ]);
    $this->travel(1)->minutes();

    // Ensure unread > 14 if dynamic limit is checked on refresh
    for ($i = 0; $i < 15; $i++) {
        ExtractedEmail::factory()->create([
            'user_id' => $user->id,
            'source_id' => $source->id,
            'subject' => "Unread Context {$i}",
            'sent_at' => now()->subDays(20)->subMinutes($i),
            'read_at' => null,
        ]);
    }

    $scorerMock = Mockery::mock(UpdateScorer::class);
    $scorerMock->shouldReceive('score')->andReturn([
        'ranking' => 66,
        'label' => 66,
        'has_spike' => false,
        'source_age_hours' => 240,
    ]);
    app()->instance(UpdateScorer::class, $scorerMock);

    $home = Livewire::test(UserUpdates::class, ['mode' => 'updates'])
        ->call('loadFeeds');

    // Poll 1 -> detects worth_reading pending item
    $home->call('refreshIntelligenceSummary');
    expect($home->get('spotlightPendingCount'))->toBe(1);

    // Poll 2 -> pending_count survives subsequent poll without new candidates
    $home->call('refreshIntelligenceSummary');
    expect($home->get('spotlightPendingCount'))->toBe(1);

    // Banner renders even when spotlight is empty and hide_empty_spotlight is true
    expect($home->html())
        ->toContain('New items available')
        ->toContain('Refresh list');

    // Click Refresh -> only the new item appears, without backfilling old ones
    $home->call('refreshSpotlight');
    expect($home->get('spotlightPendingCount'))->toBe(0)
        ->and(collect($home->get('spotlight'))->pluck('id')->all())->toBe([$newEmail->id]);

    // Also verify pending_items are pruned before early return if read/disabled
    $pendingEmail = ExtractedEmail::factory()->create([
        'user_id' => $user->id,
        'source_id' => $source->id,
        'subject' => 'Will Be Read Before Poll',
        'sent_at' => now()->subHours(24)->addSeconds(30),
        'read_at' => null,
    ]);
    $this->travel(1)->minutes();
    $engine = app(SpotlightEngine::class);
    $engine->spotlight($user->id);
    expect(SpotlightSnapshotCache::get($user->id)['pending_count'] ?? 0)->toBe(1);

    $pendingEmail->update(['read_at' => now()]);
    $afterRead = $engine->spotlight($user->id);
    expect($afterRead['pending_count'] ?? 0)->toBe(0)
        ->and($afterRead['pending_items'] ?? [])->toBe([]);
});

it('keeps only the visible Spotlight cards in the snapshot so held-back cards never surface later', function () {
    $userId = \App\Models\User::factory()->create()->id;
    $items = collect(range(1, 4))->map(fn ($i) => ['id' => (string) $i, 'type' => 'single', 'source_id' => $i])->all();
    \App\Cache\SpotlightSnapshotCache::put($userId, [
        'items' => $items,
        'ids' => ['1', '2', '3', '4'],
        'initial_count' => 4,
        'generated_at' => now()->toIso8601String(),
    ]);

    app(\App\Domain\Updates\SpotlightEngine::class)->trimSnapshot($userId, 2);

    $snap = \App\Cache\SpotlightSnapshotCache::get($userId);
    expect(collect($snap['items'])->pluck('id')->all())->toBe(['1', '2'])
        ->and($snap['ids'])->toBe(['1', '2'])
        ->and($snap['initial_count'])->toBe(2);

    // A limit at or above the stored count changes nothing.
    app(\App\Domain\Updates\SpotlightEngine::class)->trimSnapshot($userId, 4);
    expect(\App\Cache\SpotlightSnapshotCache::get($userId)['ids'])->toBe(['1', '2']);
});

it('drops Spotlight cards whose email was moved to Trash', function () {
    $user = \App\Models\User::factory()->create();
    $source = \App\Models\Source::factory()->create();
    \App\Models\UserSourceSetting::factory()->create(['user_id' => $user->id, 'source_id' => $source->id, 'status' => 'active']);
    $kept = \App\Models\ExtractedEmail::factory()->create(['user_id' => $user->id, 'source_id' => $source->id, 'read_at' => null]);
    $trashed = \App\Models\ExtractedEmail::factory()->create(['user_id' => $user->id, 'source_id' => $source->id, 'read_at' => null]);

    \App\Cache\SpotlightSnapshotCache::put($user->id, [
        'items' => [
            ['id' => $kept->id, 'type' => 'single', 'source_id' => $source->id],
            ['id' => $trashed->id, 'type' => 'single', 'source_id' => $source->id],
        ],
        'ids' => [$kept->id, $trashed->id],
        'initial_count' => 2,
        'generated_at' => now()->toIso8601String(),
    ]);

    $trashed->delete();

    $snap = app(\App\Domain\Updates\SpotlightEngine::class)->spotlight($user->id);

    expect(collect($snap['items'])->pluck('id')->all())->toBe([$kept->id]);
});

it('never offers a card Spotlight already selected and dropped as new again', function () {
    $userId = \App\Models\User::factory()->create()->id;
    $items = collect(range(1, 4))->map(fn ($i) => ['id' => (string) $i, 'type' => 'single', 'source_id' => $i])->all();
    \App\Cache\SpotlightSnapshotCache::put($userId, [
        'items' => $items,
        'ids' => ['1', '2', '3', '4'],
        'initial_count' => 4,
        'generated_at' => now()->toIso8601String(),
    ]);

    app(\App\Domain\Updates\SpotlightEngine::class)->trimSnapshot($userId, 2);

    $snap = \App\Cache\SpotlightSnapshotCache::get($userId);
    expect($snap['seen_ids'])->toContain('3', '4')
        ->and($snap['ids'])->toBe(['1', '2']);
});
