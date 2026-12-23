<?php

declare(strict_types=1);

use App\Cache\FeedSnapshotCache;
use App\Domain\Updates\UpdateScorer;
use App\Enums\SourceType;
use App\Livewire\GlobalDisableHandler;
use App\Livewire\UserUpdates;
use App\Models\ExtractedEmail;
use App\Models\Source;
use App\Models\User;
use App\Models\UserSourceSetting;
use Illuminate\Support\Facades\Cache;
use Livewire\Livewire;

beforeEach(function () {
    Cache::flush();
});

it('keeps disabled rows in place, allows opening reader, and restores on undo before reload', function () {
    $user = User::factory()->create([
        'created_at' => now()->subDays(60),
        'preferences' => [
            'has_seen_disable_modal' => true,
            'home_feed' => ['pulse' => false, 'spotlight' => true],
        ],
    ]);
    $this->actingAs($user);

    $source = Source::factory()->create([
        'source_name' => 'Disable Journey Source',
        'source_type' => SourceType::Email,
        'created_at' => now()->subDays(10),
    ]);

    $setting = UserSourceSetting::factory()->create([
        'user_id' => $user->id,
        'source_id' => $source->id,
        'status' => 'active',
        'created_at' => now()->subDays(10),
    ]);

    $email = ExtractedEmail::factory()->create([
        'user_id' => $user->id,
        'source_id' => $source->id,
        'subject' => 'Disable Journey Email',
        'sent_at' => now()->subHours(25),
        'read_at' => null,
    ]);

    $scorerMock = Mockery::mock(UpdateScorer::class);
    $scorerMock->shouldReceive('score')->andReturn([
        'ranking' => 92,
        'label' => 92,
        'has_spike' => false,
        'source_age_hours' => 240,
    ]);
    app()->instance(UpdateScorer::class, $scorerMock);

    $home = Livewire::test(UserUpdates::class, ['mode' => 'updates'])
        ->call('loadFeeds');

    $html = $home->html();
    expect($html)
        ->toContain('Disable Journey Email')
        ->toContain("'opacity-50': isDisabled || isSourceDisabled || (section === 'spotlight' && isSourcePenalized)")
        ->toContain("'pointer-events-none': isDisabled,");

    // Disable -> row stays in-session
    Livewire::test(GlobalDisableHandler::class)
        ->dispatch('toggle-disable', sourceId: $source->id);

    $home->dispatch(
        'business.list.status.changed',
        action: 'items_mute_toggled',
        ids: [$source->id],
        data: ['isSourceDisabled' => true]
    );

    expect($setting->fresh()->status)->toBe('disabled')
        ->and(collect($home->get('updates'))->pluck('id')->all())->toContain($email->id);

    // Clicking subject on dimmed row still opens the reader
    $home->call('selectListItem', $email->id, 'all');
    expect($home->get('update_item')['id'] ?? null)->toBe($email->id);

    // Undo disable -> reload -> row remains
    Livewire::test(GlobalDisableHandler::class)
        ->dispatch('toggle-disable', sourceId: $source->id);

    $home->dispatch(
        'business.list.status.changed',
        action: 'items_mute_toggled',
        ids: [$source->id],
        data: ['isSourceDisabled' => false]
    );

    expect($setting->fresh()->status)->toBe('active');

    $reloaded = Livewire::test(UserUpdates::class, ['mode' => 'updates'])
        ->call('loadFeeds');

    expect(collect($reloaded->get('updates'))->pluck('id')->all())->toContain($email->id);
});

it('syncs lessFromSource for the source\'s Spotlight card, allows undo, and excludes on reload when penalized', function () {
    $user = User::factory()->create([
        'created_at' => now()->subDays(60),
        'preferences' => [
            'home_feed' => ['pulse' => false, 'spotlight' => true],
        ],
    ]);
    $this->actingAs($user);

    $source = Source::factory()->create([
        'source_name' => 'Multi Card Source',
        'source_type' => SourceType::Email,
        'created_at' => now()->subDays(10),
    ]);

    $setting = UserSourceSetting::factory()->create([
        'user_id' => $user->id,
        'source_id' => $source->id,
        'status' => 'active',
        'intelligence_weight' => 1.0,
        'created_at' => now()->subDays(10),
    ]);

    $email1 = ExtractedEmail::factory()->create([
        'user_id' => $user->id,
        'source_id' => $source->id,
        'subject' => 'Spotlight Card One',
        'sent_at' => now()->subDays(3),
        'read_at' => null,
    ]);

    $email2 = ExtractedEmail::factory()->create([
        'user_id' => $user->id,
        'source_id' => $source->id,
        'subject' => 'Spotlight Card Two',
        'sent_at' => now()->subDays(5),
        'read_at' => null,
    ]);

    // Ensure total unread > 14 so SpotlightEngine::getDynamicLimit() returns >= 2 cards
    $fillerSource = Source::factory()->create([
        'source_name' => 'Filler Source',
        'source_type' => SourceType::Email,
        'created_at' => now()->subDays(10),
    ]);
    UserSourceSetting::factory()->create([
        'user_id' => $user->id,
        'source_id' => $fillerSource->id,
        'status' => 'active',
        'created_at' => now()->subDays(10),
    ]);
    for ($i = 0; $i < 15; $i++) {
        ExtractedEmail::factory()->create([
            'user_id' => $user->id,
            'source_id' => $fillerSource->id,
            'subject' => "Filler Email {$i}",
            'sent_at' => now()->subDays(10)->subMinutes($i),
            'read_at' => null,
        ]);
    }

    $scorerMock = Mockery::mock(UpdateScorer::class);
    $scorerMock->shouldReceive('score')->andReturnUsing(function ($item) use ($source) {
        return [
            'ranking' => $item->source_id === $source->id ? 95 : 72,
            'label' => $item->source_id === $source->id ? 95 : 72,
            'has_spike' => false,
            'source_age_hours' => 240,
        ];
    });
    app()->instance(UpdateScorer::class, $scorerMock);

    $home = Livewire::test(UserUpdates::class, ['mode' => 'updates'])
        ->call('loadFeeds');

    // One pick per source: the newer email is shown, the other stays out.
    expect(collect($home->get('spotlight'))->pluck('id')->all())->toContain($email1->id)->not->toContain($email2->id);
    expect($home->html())
        ->toContain('get isSourcePenalized()')
        ->toContain("Alpine.store('sourceState').get(this.sourceId).isSourcePenalized")
        ->toContain('data-testid="update-row-indicator-less"');

    // Click Less on the card -> it stays in Spotlight and in the snapshot, the store event syncs it
    $home->call('lessFromSource', $source->id)
        ->assertDispatched(
            'business.list.status.changed',
            action: 'items_penalized_toggled',
            ids: [$source->id],
            data: ['isSourcePenalized' => true]
        );

    expect((float) $setting->fresh()->intelligence_weight)->toBe(0.5)
        ->and(collect($home->get('spotlight'))->pluck('id')->all())->toContain($email1->id)
        ->and(array_column(FeedSnapshotCache::get($user->id, 'spotlight')['shown'] ?? [], 'key'))->toContain((string) $email1->id);

    // Clicking subject on dimmed card still opens reader
    $home->call('selectListItem', $email1->id, 'spotlight');
    expect($home->get('update_item')['id'] ?? null)->toBe($email1->id);

    // Undo from the card -> restores weight to 1.0 and dispatches isSourcePenalized: false
    $home->call('lessFromSource', $source->id)
        ->assertDispatched(
            'business.list.status.changed',
            action: 'items_penalized_toggled',
            ids: [$source->id],
            data: ['isSourcePenalized' => false]
        );

    expect((float) $setting->fresh()->intelligence_weight)->toBe(1.0);

    // Penalize again and reload -> Step 1 removes penalized source from Spotlight
    $home->call('lessFromSource', $source->id);
    $reloaded = Livewire::test(UserUpdates::class, ['mode' => 'updates'])
        ->call('loadFeeds');

    expect(collect($reloaded->get('spotlight'))->pluck('id')->all())->not->toContain($email1->id, $email2->id);
});

it('renders burst card SourceStateStore dimming and undo indicators in spotlight/today and shows the disable indicator in every list but the penalty one only in spotlight', function () {
    $user = User::factory()->create();
    $this->actingAs($user);

    $burst = [
        'id' => 'burst-100',
        'type' => 'burst',
        'count' => 2,
        'unread_count' => 2,
        'source' => [
            'id' => 42,
            'name' => 'Burst Source',
            'domain' => 'burst.example.com',
            'is_disabled' => true,
            'is_penalized' => true,
        ],
        'items' => [
            [
                'id' => 1001,
                'source_id' => 42,
                'subject' => 'Burst Item 1',
                'sent_at' => now()->subMinutes(10)->toIso8601String(),
                'read_at' => null,
            ],
            [
                'id' => 1002,
                'source_id' => 42,
                'subject' => 'Burst Item 2',
                'sent_at' => now()->subMinutes(20)->toIso8601String(),
                'read_at' => null,
            ],
        ],
    ];

    $spotlightHtml = view('livewire.updates.partials.burst-group', [
        'burst' => $burst,
        'section' => 'spotlight',
        'collectionItemType' => 'updates',
        'previewLastUpdate' => true,
    ])->render();

    expect($spotlightHtml)
        ->toContain("Alpine.store('sourceState').get(this.sourceId).isSourceDisabled")
        ->toContain("Alpine.store('sourceState').get(this.sourceId).isSourcePenalized")
        ->toContain("section === 'spotlight' && isSourcePenalized")
        ->toContain('data-testid="burst-indicator-disable"')
        ->toContain('data-testid="burst-indicator-less"');

    $todayHtml = view('livewire.updates.partials.burst-group', [
        'burst' => $burst,
        'section' => 'all',
        'collectionItemType' => 'updates',
        'previewLastUpdate' => true,
    ])->render();

    expect($todayHtml)
        ->toContain('data-testid="burst-indicator-disable"')
        ->not->toContain('data-testid="burst-indicator-less"');

    $savedHtml = view('livewire.updates.partials.burst-group', [
        'burst' => $burst,
        'section' => 'saved',
        'collectionItemType' => 'saved',
        'previewLastUpdate' => true,
    ])->render();

    // Indicators are shown the same way in every list; only the penalty marker is Spotlight-only.
    expect($savedHtml)
        ->toContain('isSourceDisabled')
        ->toContain('data-testid="burst-indicator-disable"')
        ->not->toContain('data-testid="burst-indicator-less"');
});
