<?php

declare(strict_types=1);

use App\Cache\SpotlightSettingsCache;
use App\Cache\SpotlightSnapshotCache;
use App\Domain\Updates\SpotlightEngine;
use App\Domain\Updates\UpdateScorer;
use App\Enums\SourceType;
use App\Events\Cache\SourcesChanged;
use App\Events\Cache\SourceSettingsChanged;
use App\Events\Cache\UpdatesDeleted;
use App\Events\Cache\UpdatesIngested;
use App\Events\Cache\UpdatesRead;
use App\Events\Cache\UserPreferencesChanged;
use App\Livewire\UserUpdates;
use App\Models\ExtractedEmail;
use App\Models\Source;
use App\Models\User;
use App\Models\UserSourceSetting;
use App\Services\UpdateService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function () {
    Cache::flush();
});

it('invalidates SpotlightSnapshotCache only for matching events and UpdatesRead scopes', function (
    callable $dispatch,
    bool $shouldInvalidate
) {
    $userId = 42;
    $snapshot = [
        'items' => [['id' => 1, 'type' => 'update', 'subject' => 'Cached']],
        'ids' => [1],
        'generated_at' => now()->subMinutes(5)->toIso8601String(),
    ];

    SpotlightSnapshotCache::put($userId, $snapshot);

    $dispatch($userId);

    $after = SpotlightSnapshotCache::get($userId);

    if ($shouldInvalidate) {
        expect($after)->toBeNull();
    } else {
        expect($after)->toBe($snapshot);
    }
})->with([
    'UpdatesRead all' => [fn (int $id) => UpdatesRead::dispatch($id, 'all'), false],
    'UpdatesRead source' => [fn (int $id) => UpdatesRead::dispatch($id, 'source'), false],
    'UpdatesRead watchlist' => [fn (int $id) => UpdatesRead::dispatch($id, 'watchlist'), false],
    'UpdatesRead single' => [fn (int $id) => UpdatesRead::dispatch($id, 'single'), false],
    'UpdatesRead auto' => [fn (int $id) => UpdatesRead::dispatch($id, 'auto'), false],
    'UpdatesRead favorites' => [fn (int $id) => UpdatesRead::dispatch($id, 'favorites'), false],
    'SourceSettingsChanged' => [fn (int $id) => SourceSettingsChanged::dispatch($id, 99), false],
    'UpdatesIngested' => [fn (int $id) => UpdatesIngested::dispatch($id, [1]), false],
    'UpdatesDeleted' => [fn (int $id) => UpdatesDeleted::dispatch($id), false],
    'SourcesChanged' => [fn (int $id) => SourcesChanged::dispatch($id), false],
    'UserPreferencesChanged' => [fn (int $id) => UserPreferencesChanged::dispatch($id), false],
]);

it('invalidates SpotlightSettingsCache on SourceSettingsChanged and SourcesChanged while keeping snapshot on SourcesChanged', function () {
    $userId = 7;
    $snapshot = [
        'items' => [['id' => 10, 'type' => 'update']],
        'ids' => [10],
        'generated_at' => now()->toIso8601String(),
    ];

    SpotlightSnapshotCache::put($userId, $snapshot);

    $mutedCalls = 0;
    $watchlistCalls = 0;
    $weightsCalls = 0;

    SpotlightSettingsCache::remember($userId, function () use (&$mutedCalls) {
        $mutedCalls++;

        return [1];
    }, 'muted');
    SpotlightSettingsCache::remember($userId, function () use (&$watchlistCalls) {
        $watchlistCalls++;

        return [2];
    }, 'watchlist');
    SpotlightSettingsCache::remember($userId, function () use (&$weightsCalls) {
        $weightsCalls++;

        return [3 => 0.5];
    }, 'weights');

    SourcesChanged::dispatch($userId);

    expect(SpotlightSnapshotCache::get($userId))->toBe($snapshot);

    expect(SpotlightSettingsCache::remember($userId, function () use (&$mutedCalls) {
        $mutedCalls++;

        return [11];
    }, 'muted'))->toBe([11])
        ->and(SpotlightSettingsCache::remember($userId, function () use (&$watchlistCalls) {
            $watchlistCalls++;

            return [22];
        }, 'watchlist'))->toBe([22])
        ->and(SpotlightSettingsCache::remember($userId, function () use (&$weightsCalls) {
            $weightsCalls++;

            return [3 => 1.0];
        }, 'weights'))->toBe([3 => 1.0])
        ->and($mutedCalls)->toBe(2)
        ->and($watchlistCalls)->toBe(2)
        ->and($weightsCalls)->toBe(2);

    SourceSettingsChanged::dispatch($userId, 3);

    expect(SpotlightSnapshotCache::get($userId))->toBe($snapshot)
        ->and(SpotlightSettingsCache::remember($userId, function () use (&$weightsCalls) {
            $weightsCalls++;

            return [3 => 0.25];
        }, 'weights'))->toBe([3 => 0.25])
        ->and($weightsCalls)->toBe(3);
});

it('keeps the Spotlight snapshot after new email ingestion and exposes pending_count', function () {
    $user = User::factory()->create(['created_at' => now()->subDays(60)]);
    $source = Source::factory()->create([
        'source_type' => SourceType::Email,
        'created_at' => now()->subDays(10),
    ]);

    UserSourceSetting::factory()->create([
        'user_id' => $user->id,
        'source_id' => $source->id,
        'status' => 'active',
        'watchlist_type' => null,
        'created_at' => now()->subDays(10),
    ]);

    $generatedAt = now()->subMinutes(10)->toIso8601String();
    $initialSnapshot = [
        'items' => [['id' => 999, 'type' => 'update', 'source_id' => $source->id, 'subject' => 'Existing']],
        'ids' => [999],
        'generated_at' => $generatedAt,
    ];

    SpotlightSnapshotCache::put($user->id, $initialSnapshot);

    $newEmail = ExtractedEmail::factory()->create([
        'user_id' => $user->id,
        'source_id' => $source->id,
        'subject' => 'Breaking Fresh Update',
        'sent_at' => now()->subHours(24)->subMinutes(5),
        'read_at' => null,
    ]);

    UpdatesIngested::dispatch($user->id, [$source->id]);

    expect(SpotlightSnapshotCache::get($user->id))->toBe($initialSnapshot);

    $scorerMock = Mockery::mock(UpdateScorer::class);
    $scorerMock->shouldReceive('score')
        ->once()
        ->andReturn([
            'ranking' => 95,
            'label' => 95,
            'has_spike' => false,
            'source_age_hours' => 240,
        ]);
    app()->instance(UpdateScorer::class, $scorerMock);

    $result = app(SpotlightEngine::class)->spotlight($user->id);

    expect($result['generated_at'])->toBe($generatedAt)
        ->and($result['pending_count'])->toBe(1)
        ->and($result['pending_items'])->toHaveCount(1)
        ->and($result['pending_items'][0]['id'])->toBe($newEmail->id);
});

it('updates single items in place inside the tagged Spotlight snapshot', function () {
    $userId = 55;
    $engine = app(SpotlightEngine::class);

    SpotlightSnapshotCache::put($userId, [
        'items' => [
            ['id' => 101, 'type' => 'update', 'subject' => 'Read Test', 'read_at' => null],
        ],
        'ids' => [101],
        'generated_at' => now()->toIso8601String(),
    ]);

    $readAt = now()->toIso8601String();
    $engine->updateItemInCache($userId, 101, ['read_at' => $readAt]);

    $snap = SpotlightSnapshotCache::get($userId);
    expect($snap['items'][0]['read_at'])->toBe($readAt);
});

it('preserves SpotlightSnapshotCache server-side on markAllAsRead and markSourceAsRead without Livewire', function () {
    $user = User::factory()->create();
    $source = Source::factory()->create(['source_type' => SourceType::Email]);

    ExtractedEmail::factory()->create([
        'user_id' => $user->id,
        'source_id' => $source->id,
        'read_at' => null,
    ]);

    SpotlightSnapshotCache::put($user->id, [
        'items' => [['id' => 1, 'type' => 'update']],
        'ids' => [1],
        'generated_at' => now()->toIso8601String(),
    ]);

    app(UpdateService::class)->markSourceAsRead($user->id, $source->id);

    expect(SpotlightSnapshotCache::get($user->id))->not->toBeNull();

    ExtractedEmail::factory()->create([
        'user_id' => $user->id,
        'source_id' => $source->id,
        'read_at' => null,
    ]);

    SpotlightSnapshotCache::put($user->id, [
        'items' => [['id' => 2, 'type' => 'update']],
        'ids' => [2],
        'generated_at' => now()->toIso8601String(),
    ]);

    app(UpdateService::class)->markAllAsRead($user->id);

    expect(SpotlightSnapshotCache::get($user->id))->not->toBeNull();
});

it('invalidates SpotlightSettingsCache on UserUpdates::lessFromSource while preserving SpotlightSnapshotCache', function () {
    $user = User::factory()->create();
    $source = Source::factory()->create(['source_type' => SourceType::Email]);
    $otherSource = Source::factory()->create(['source_type' => SourceType::Email]);

    UserSourceSetting::factory()->create([
        'user_id' => $user->id,
        'source_id' => $source->id,
        'status' => 'active',
        'intelligence_weight' => 1.0,
    ]);

    $weightComputations = 0;
    $initialWeights = SpotlightSettingsCache::remember($user->id, function () use (&$weightComputations, $source) {
        $weightComputations++;

        return [$source->id => 1.0];
    }, 'weights');
    expect($initialWeights)->toBe([$source->id => 1.0]);

    // Real, unread emails: the snapshot drops items that no longer exist.
    $first = ExtractedEmail::factory()->create(['user_id' => $user->id, 'source_id' => $source->id, 'read_at' => null]);
    $second = ExtractedEmail::factory()->create(['user_id' => $user->id, 'source_id' => $otherSource->id, 'read_at' => null]);

    SpotlightSnapshotCache::put($user->id, [
        'items' => [
            ['id' => $first->id, 'type' => 'update', 'source_id' => $source->id],
            ['id' => $second->id, 'type' => 'update', 'source_id' => $otherSource->id],
        ],
        'ids' => [$first->id, $second->id],
        'generated_at' => now()->toIso8601String(),
    ]);

    $this->actingAs($user);

    Livewire::test(UserUpdates::class)
        ->call('lessFromSource', $source->id)
        ->assertDispatched(
            'business.list.status.changed',
            action: 'items_penalized_toggled',
            ids: [$source->id],
            data: ['isSourcePenalized' => true]
        );

    $refreshedWeights = SpotlightSettingsCache::remember($user->id, function () use (&$weightComputations, $source) {
        $weightComputations++;

        return [$source->id => (float) UserSourceSetting::where('source_id', $source->id)->value('intelligence_weight')];
    }, 'weights');

    $snap = SpotlightSnapshotCache::get($user->id);

    expect($weightComputations)->toBe(2)
        ->and($refreshedWeights[$source->id])->toBe(0.5)
        ->and($snap)->not->toBeNull()
        ->and($snap['items'])->toHaveCount(2);
});
