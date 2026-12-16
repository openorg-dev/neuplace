<?php

declare(strict_types=1);

use App\Cache\SpotlightSettingsCache;
use App\Cache\SpotlightSnapshotCache;
use App\Domain\Updates\SpotlightEngine;
use App\Domain\Updates\UpdateScorer;
use App\Enums\SourceType;
use App\Models\ExtractedEmail;
use App\Models\Source;
use App\Models\User;
use App\Models\UserSourceSetting;
use Illuminate\Support\Facades\Cache;

beforeEach(function () {
    Cache::flush();
});

it('excludes penalized favorite sources from initial Spotlight generation', function () {
    $user = User::factory()->create(['created_at' => now()->subDays(60)]);

    $penalizedFavorite = Source::factory()->create([
        'source_name' => 'Penalized Favorite',
        'source_type' => SourceType::Email,
        'created_at' => now()->subDays(10),
    ]);

    $normalSource = Source::factory()->create([
        'source_name' => 'Normal Source',
        'source_type' => SourceType::Email,
        'created_at' => now()->subDays(10),
    ]);

    UserSourceSetting::factory()->create([
        'user_id' => $user->id,
        'source_id' => $penalizedFavorite->id,
        'status' => 'active',
        'is_favorite' => true,
        'intelligence_weight' => 0.5,
        'watchlist_type' => null,
        'created_at' => now()->subDays(10),
    ]);

    UserSourceSetting::factory()->create([
        'user_id' => $user->id,
        'source_id' => $normalSource->id,
        'status' => 'active',
        'is_favorite' => false,
        'intelligence_weight' => 1.0,
        'watchlist_type' => null,
        'created_at' => now()->subDays(10),
    ]);

    $penalizedEmail = ExtractedEmail::factory()->create([
        'user_id' => $user->id,
        'source_id' => $penalizedFavorite->id,
        'subject' => 'Penalized Favorite Update',
        'sent_at' => now()->subHours(25),
        'read_at' => null,
    ]);

    $normalEmail = ExtractedEmail::factory()->create([
        'user_id' => $user->id,
        'source_id' => $normalSource->id,
        'subject' => 'Normal Update',
        'sent_at' => now()->subHours(26),
        'read_at' => null,
    ]);

    $scorerMock = Mockery::mock(UpdateScorer::class);
    $scorerMock->shouldReceive('score')
        ->andReturn([
            'ranking' => 95,
            'label' => 95,
            'has_spike' => false,
            'source_age_hours' => 240,
        ]);
    app()->instance(UpdateScorer::class, $scorerMock);

    $result = app(SpotlightEngine::class)->spotlight($user->id);

    expect($result['ids'])->toContain($normalEmail->id)
        ->and($result['ids'])->not->toContain($penalizedEmail->id);
});

it('removes newly penalized sources from cached snapshot and pending query on next Spotlight load, and allows them back when restored', function () {
    $user = User::factory()->create(['created_at' => now()->subDays(60)]);

    $sourceA = Source::factory()->create([
        'source_name' => 'Source A',
        'source_type' => SourceType::Email,
        'created_at' => now()->subDays(10),
    ]);

    $sourceB = Source::factory()->create([
        'source_name' => 'Source B',
        'source_type' => SourceType::Email,
        'created_at' => now()->subDays(10),
    ]);

    $settingA = UserSourceSetting::factory()->create([
        'user_id' => $user->id,
        'source_id' => $sourceA->id,
        'status' => 'active',
        'intelligence_weight' => 1.0,
        'watchlist_type' => null,
        'created_at' => now()->subDays(10),
    ]);

    UserSourceSetting::factory()->create([
        'user_id' => $user->id,
        'source_id' => $sourceB->id,
        'status' => 'active',
        'intelligence_weight' => 1.0,
        'watchlist_type' => null,
        'created_at' => now()->subDays(10),
    ]);

    $emailA1 = ExtractedEmail::factory()->create([
        'user_id' => $user->id,
        'source_id' => $sourceA->id,
        'subject' => 'Source A Initial',
        'sent_at' => now()->subHours(25),
        'read_at' => null,
    ]);

    $emailB = ExtractedEmail::factory()->create([
        'user_id' => $user->id,
        'source_id' => $sourceB->id,
        'subject' => 'Source B Initial',
        'sent_at' => now()->subHours(26),
        'read_at' => null,
    ]);

    $scorerMock = Mockery::mock(UpdateScorer::class);
    $scorerMock->shouldReceive('score')
        ->andReturn([
            'ranking' => 92,
            'label' => 92,
            'has_spike' => false,
            'source_age_hours' => 240,
        ]);
    app()->instance(UpdateScorer::class, $scorerMock);

    $engine = app(SpotlightEngine::class);

    // 1. Initial Spotlight includes both Source A and Source B.
    $initial = $engine->spotlight($user->id);
    expect($initial['ids'])->toContain($emailA1->id, $emailB->id);

    // 2. Penalize Source A and create a new email from Source A after snapshot generation.
    $settingA->update(['intelligence_weight' => 0.5]);
    SpotlightSettingsCache::invalidate($user->id);

    $emailA2 = ExtractedEmail::factory()->create([
        'user_id' => $user->id,
        'source_id' => $sourceA->id,
        'subject' => 'Source A New After Penalty',
        'sent_at' => now()->subHours(24)->addSeconds(30),
        'read_at' => null,
    ]);
    $this->travel(1)->minutes();

    // Next spotlight() call re-filters cached snapshot and excludes Source A from pending items.
    $afterPenalty = $engine->spotlight($user->id);
    $remainingSourceIds = collect($afterPenalty['items'])
        ->map(fn ($item) => $item['source_id'] ?? ($item['source']['id'] ?? null))
        ->all();

    expect($remainingSourceIds)->toContain($sourceB->id)
        ->and($remainingSourceIds)->not->toContain($sourceA->id)
        ->and($afterPenalty['pending_count'] ?? 0)->toBe(0);

    // 3. Restore Source A weight and regenerate -> Source A can enter Spotlight again.
    $settingA->update(['intelligence_weight' => 1.0]);
    SpotlightSettingsCache::invalidate($user->id);
    SpotlightSnapshotCache::invalidate($user->id);

    $afterRestore = $engine->spotlight($user->id);
    expect($afterRestore['ids'])->toContain($emailA2->id);
});

it('allows a penalized source back into Spotlight generation when intelligence_weight is restored to 1.0', function () {
    $user = User::factory()->create(['created_at' => now()->subDays(60)]);

    $source = Source::factory()->create([
        'source_name' => 'Restorable Source',
        'source_type' => SourceType::Email,
        'created_at' => now()->subDays(10),
    ]);

    $setting = UserSourceSetting::factory()->create([
        'user_id' => $user->id,
        'source_id' => $source->id,
        'status' => 'active',
        'intelligence_weight' => 0.5,
        'watchlist_type' => null,
        'created_at' => now()->subDays(10),
    ]);

    $email = ExtractedEmail::factory()->create([
        'user_id' => $user->id,
        'source_id' => $source->id,
        'subject' => 'Restorable Spotlight Email',
        'sent_at' => now()->subHours(25),
        'read_at' => null,
    ]);

    $scorerMock = Mockery::mock(UpdateScorer::class);
    $scorerMock->shouldReceive('score')
        ->andReturn([
            'ranking' => 95,
            'label' => 95,
            'has_spike' => false,
            'source_age_hours' => 240,
        ]);
    app()->instance(UpdateScorer::class, $scorerMock);

    $engine = app(SpotlightEngine::class);

    // Initially penalized -> excluded
    expect($engine->spotlight($user->id)['ids'])->not->toContain($email->id);

    // Restore weight to 1.0 and regenerate -> included
    $setting->update(['intelligence_weight' => 1.0]);
    SpotlightSettingsCache::invalidate($user->id);
    SpotlightSnapshotCache::invalidate($user->id);

    expect($engine->spotlight($user->id)['ids'])->toContain($email->id);
});
