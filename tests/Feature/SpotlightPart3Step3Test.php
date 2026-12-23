<?php

declare(strict_types=1);

use App\Cache\FeedSnapshotCache;
use App\Domain\Feed\FeedContext;
use App\Domain\Feed\FeedSnapshotService;
use App\Domain\Feed\Spotlight\SpotlightSection;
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

it('stays empty without 30-day refill after emptying Spotlight via disable, less, or bulk-read, and a poll does not refill it', function () {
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

    $service = app(FeedSnapshotService::class);
    $section = app(SpotlightSection::class);
    $context = new FeedContext(unreadCount: 60);

    $initial = $service->enter($user, $section, $context);
    expect(collect($initial['cards'])->pluck('id')->sort()->values()->all())
        ->toBe(collect([$emailA->id, $emailB->id, $emailC->id, $emailD->id])->sort()->values()->all());

    // 1. Disable source A & D, 2. Less source B, 3. Bulk-read source C
    Livewire::test(GlobalDisableHandler::class)->dispatch('toggle-disable', sourceId: $sourceA->id);
    Livewire::test(GlobalDisableHandler::class)->dispatch('toggle-disable', sourceId: $sourceD->id);
    Livewire::test(UserUpdates::class)->call('lessFromSource', $sourceB->id);
    Livewire::test(GlobalMarkReadHandler::class)->call('markAsRead', $sourceC->id);

    // The stored list still exists (not wiped for a 30-day refill)
    expect(FeedSnapshotCache::get($user->id, 'spotlight'))->not->toBeNull();

    // Disabled and penalized sources are gone at once; the read card stays until the next page entry.
    $afterActions = $service->view($user, $section, $context);
    expect(collect($afterActions['cards'])->pluck('id')->all())->toBe([$emailC->id]);

    // A poll never pulls the older backfill candidates in behind the user's back.
    $this->travel(31)->minutes();
    $service->refresh($user, $section, $context);
    $afterPoll = $service->view($user, $section, $context);
    expect(collect($afterPoll['cards'])->pluck('id')->all())->toBe([$emailC->id])
        ->and($afterPoll['has_new'])->toBeFalse()
        ->and($afterPoll['pending_count'])->toBe(0);
});

it('drops read burst members on page entry, keeps active PulseEvent read items, and renders the burst-group listeners', function () {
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

    FeedSnapshotCache::put($user->id, [
        'shown' => [
            ['key' => (string) $burstEmail1->id, 'meta' => ['source_id' => $burstSource->id, 'label' => 'worth_reading', 'score' => 90.0]],
            ['key' => (string) $burstEmail2->id, 'meta' => ['source_id' => $burstSource->id, 'label' => 'worth_reading', 'score' => 90.0]],
            ['key' => (string) $pulseReadEmail->id, 'meta' => ['source_id' => $pulseSource->id, 'label' => 'worth_reading', 'score' => 80.0]],
        ],
        'pending' => [],
        'seen' => [(string) $burstEmail1->id, (string) $burstEmail2->id, (string) $pulseReadEmail->id],
        'hidden' => [],
        'generated_at' => now()->subMinutes(30)->toIso8601String(),
    ], 'spotlight');

    $service = app(FeedSnapshotService::class);
    $section = app(SpotlightSection::class);
    $context = new FeedContext(unreadCount: 60);

    // Before page entry the burst still holds both members (one read, one unread).
    $before = $service->view($user, $section, $context);
    $burst = collect($before['cards'])->firstWhere('type', 'burst');
    expect($burst)->not->toBeNull()->and($burst['items'])->toHaveCount(2);

    $burstHtml = view('livewire.updates.partials.burst-group', [
        'burst' => $burst,
        'section' => 'spotlight',
        'collectionItemType' => 'updates',
        'previewLastUpdate' => true,
    ])->render();

    expect($burstHtml)
        ->toContain("context: 'updates'")
        ->toContain("eventName === 'list_status_changed'")
        ->toContain('data?.type && String(data.type) === this.context');

    // Page entry drops the read burst member, keeps the unread one, and keeps the read card
    // whose source has an active Pulse event.
    $after = $service->enter($user, $section, $context);

    expect(collect($after['cards'])->pluck('id')->all())->toBe([$burstEmail2->id, $pulseReadEmail->id]);
});

it('persists an empty snapshot, keeps worth_reading pending items across two polls with hide_empty_spotlight banner visible, and refreshes only the new item', function () {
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

    // An old read email (not eligible initially) so Spotlight starts empty and persists an empty snapshot.
    ExtractedEmail::factory()->create([
        'user_id' => $user->id,
        'source_id' => $source->id,
        'subject' => 'Old Read Email',
        'sent_at' => now()->subDays(10),
        'read_at' => now()->subDays(9),
    ]);

    // Ensure unread > 14 so the dynamic limit allows cards (old, so they are not new items later).
    for ($i = 0; $i < 15; $i++) {
        ExtractedEmail::factory()->create([
            'user_id' => $user->id,
            'source_id' => $source->id,
            'subject' => "Unread Context {$i}",
            'sent_at' => now()->subDays(40)->subMinutes($i),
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

    // Page entry builds the list: nothing is eligible, so the stored list is empty.
    $home = Livewire::test(UserUpdates::class, ['mode' => 'updates'])
        ->call('loadFeeds');
    expect($home->get('spotlight'))->toBe([])
        ->and(FeedSnapshotCache::get($user->id, 'spotlight'))->not->toBeNull();

    // New worth_reading item arrives by crossing the 24h boundary (score 66)
    $newEmail = ExtractedEmail::factory()->create([
        'user_id' => $user->id,
        'source_id' => $source->id,
        'subject' => 'Worth Reading Pending Item',
        'sent_at' => now()->subHours(24)->addSeconds(30),
        'read_at' => null,
    ]);
    // Past the quiet period, so the banner may appear.
    $this->travel(31)->minutes();

    // Poll 1 -> detects worth_reading pending item
    $home->call('refreshIntelligenceSummary');
    expect($home->get('spotlightPendingCount'))->toBe(1);

    // Poll 2 -> pending_count survives subsequent poll without new candidates
    $home->call('refreshIntelligenceSummary');
    expect($home->get('spotlightPendingCount'))->toBe(1);

    // Banner renders even when spotlight is empty and hide_empty_spotlight is true
    expect($home->html())
        ->toContain('New items available')
        ->toContain('wire:click="refreshSpotlight"');

    // Click Refresh -> only the new item appears, without backfilling old ones
    $home->call('refreshSpotlight');
    expect($home->get('spotlightPendingCount'))->toBe(0)
        ->and(collect($home->get('spotlight'))->pluck('id')->all())->toBe([$newEmail->id]);
});

it('does not offer a pending item that was read before the banner showed it', function () {
    $user = User::factory()->create(['created_at' => now()->subDays(60)]);
    $this->actingAs($user);

    $source = Source::factory()->create(['source_type' => SourceType::Email, 'created_at' => now()->subDays(10)]);
    UserSourceSetting::factory()->create(['user_id' => $user->id, 'source_id' => $source->id, 'status' => 'active', 'created_at' => now()->subDays(10)]);

    $scorerMock = Mockery::mock(UpdateScorer::class);
    $scorerMock->shouldReceive('score')->andReturn(['ranking' => 66, 'label' => 66, 'has_spike' => false, 'source_age_hours' => 240]);
    app()->instance(UpdateScorer::class, $scorerMock);

    $service = app(FeedSnapshotService::class);
    $section = app(SpotlightSection::class);
    $context = new FeedContext(unreadCount: 60);

    $service->enter($user, $section, $context);

    $pendingEmail = ExtractedEmail::factory()->create([
        'user_id' => $user->id,
        'source_id' => $source->id,
        'subject' => 'Will Be Read Before Poll',
        'sent_at' => now()->subHours(24)->addSeconds(30),
        'read_at' => null,
    ]);
    $this->travel(31)->minutes();

    expect($service->refresh($user, $section, $context))->toBeTrue()
        ->and($service->view($user, $section, $context)['pending_count'])->toBe(1);

    $pendingEmail->update(['read_at' => now()]);

    $view = $service->view($user, $section, $context);
    expect($view['pending_count'])->toBe(0)
        ->and($view['has_new'])->toBeFalse();
});

it('keeps only the visible Spotlight cards in the snapshot so held-back cards never surface later', function () {
    $user = User::factory()->create(['created_at' => now()->subDays(60)]);
    $this->actingAs($user);

    $scorerMock = Mockery::mock(UpdateScorer::class);
    $scorerMock->shouldReceive('score')->andReturn(['ranking' => 90, 'label' => 90, 'has_spike' => false, 'source_age_hours' => 240]);
    app()->instance(UpdateScorer::class, $scorerMock);

    // Four sources, one eligible email each; at 30 unread the limit is 2.
    $emails = [];
    foreach (range(1, 4) as $i) {
        $source = Source::factory()->create(['source_type' => SourceType::Email, 'created_at' => now()->subDays(10)]);
        UserSourceSetting::factory()->create(['user_id' => $user->id, 'source_id' => $source->id, 'status' => 'active', 'created_at' => now()->subDays(10)]);
        $emails[$i] = ExtractedEmail::factory()->create([
            'user_id' => $user->id,
            'source_id' => $source->id,
            'sent_at' => now()->subHours(25 + $i),
            'read_at' => null,
        ]);
    }

    $service = app(FeedSnapshotService::class);
    $section = app(SpotlightSection::class);
    $context = new FeedContext(unreadCount: 30);

    $view = $service->enter($user, $section, $context);
    expect($view['cards'])->toHaveCount(2);

    $snapshot = FeedSnapshotCache::get($user->id, 'spotlight');
    expect($snapshot['shown'])->toHaveCount(2)
        ->and($snapshot['seen'])->toHaveCount(2);

    // Later polls never bring the held-back cards in as "new".
    $this->travel(31)->minutes();
    expect($service->refresh($user, $section, $context))->toBeFalse()
        ->and($service->view($user, $section, $context)['cards'])->toHaveCount(2);
});

it('drops Spotlight cards whose email was moved to Trash', function () {
    $user = User::factory()->create(['created_at' => now()->subDays(60)]);
    $source = Source::factory()->create();
    UserSourceSetting::factory()->create(['user_id' => $user->id, 'source_id' => $source->id, 'status' => 'active']);
    $kept = ExtractedEmail::factory()->create(['user_id' => $user->id, 'source_id' => $source->id, 'read_at' => null]);
    $trashed = ExtractedEmail::factory()->create(['user_id' => $user->id, 'source_id' => $source->id, 'read_at' => null]);

    FeedSnapshotCache::put($user->id, [
        'shown' => [
            ['key' => (string) $kept->id, 'meta' => ['source_id' => $source->id, 'label' => 'worth_reading', 'score' => 90.0]],
            ['key' => (string) $trashed->id, 'meta' => ['source_id' => $source->id, 'label' => 'worth_reading', 'score' => 90.0]],
        ],
        'pending' => [],
        'seen' => [(string) $kept->id, (string) $trashed->id],
        'hidden' => [],
        'generated_at' => now()->toIso8601String(),
    ], 'spotlight');

    $trashed->delete();

    $view = app(FeedSnapshotService::class)->view($user, app(SpotlightSection::class), new FeedContext(unreadCount: 60));

    expect(collect($view['cards'])->flatMap(fn ($card) => ($card['type'] ?? '') === 'burst' ? $card['items'] : [$card])->pluck('id')->all())
        ->toBe([$kept->id]);
});

it('never offers a card the user dismissed as new again', function () {
    $user = User::factory()->create(['created_at' => now()->subDays(60)]);
    $this->actingAs($user);

    $scorerMock = Mockery::mock(UpdateScorer::class);
    $scorerMock->shouldReceive('score')->andReturn(['ranking' => 90, 'label' => 90, 'has_spike' => false, 'source_age_hours' => 240]);
    app()->instance(UpdateScorer::class, $scorerMock);

    $source = Source::factory()->create(['source_type' => SourceType::Email, 'created_at' => now()->subDays(10)]);
    UserSourceSetting::factory()->create(['user_id' => $user->id, 'source_id' => $source->id, 'status' => 'active', 'created_at' => now()->subDays(10)]);
    $email = ExtractedEmail::factory()->create(['user_id' => $user->id, 'source_id' => $source->id, 'sent_at' => now()->subHours(30), 'read_at' => null]);

    $service = app(FeedSnapshotService::class);
    $section = app(SpotlightSection::class);
    $context = new FeedContext(unreadCount: 60);

    expect(collect($service->enter($user, $section, $context)['cards'])->pluck('id')->all())->toBe([$email->id]);

    $service->hide($user, $section, (string) $email->id);

    $snapshot = FeedSnapshotCache::get($user->id, 'spotlight');
    expect($snapshot['hidden'])->toContain((string) $email->id)
        ->and($snapshot['shown'])->toBe([]);

    $this->travel(31)->minutes();
    expect($service->refresh($user, $section, $context))->toBeFalse()
        ->and($service->view($user, $section, $context)['pending_count'])->toBe(0);
});
