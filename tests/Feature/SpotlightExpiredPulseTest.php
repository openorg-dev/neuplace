<?php

declare(strict_types=1);

use App\Domain\Feed\Spotlight\SpotlightSection;
use App\Domain\Updates\UpdateScorer;
use App\Enums\SourceType;
use App\Models\ExtractedEmail;
use App\Models\PulseEvent;
use App\Models\Source;
use App\Models\User;
use App\Models\UserSourceSetting;
use Illuminate\Support\Facades\Cache;

beforeEach(function () {
    Cache::flush();
});

it('does not pull read emails into Spotlight candidates when their Pulse event is expired', function () {
    $user = User::factory()->create(['created_at' => now()->subDays(60)]);

    $expiredPulseSource = Source::factory()->create([
        'source_name' => 'Expired Pulse Source',
        'source_type' => SourceType::Email,
        'created_at' => now()->subDays(10),
    ]);

    UserSourceSetting::factory()->create([
        'user_id' => $user->id,
        'source_id' => $expiredPulseSource->id,
        'status' => 'active',
        'watchlist_type' => null,
        'created_at' => now()->subDays(10),
    ]);

    // Only a read email on this source; Spotlight would only pull it in via an active Pulse event.
    $readEmail = ExtractedEmail::factory()->create([
        'user_id' => $user->id,
        'source_id' => $expiredPulseSource->id,
        'subject' => 'Already Read Update',
        'sent_at' => now()->subHours(26),
        'read_at' => now()->subHour(),
    ]);

    PulseEvent::create([
        'user_id' => $user->id,
        'insight_key' => 'burst_activity',
        'source_id' => $expiredPulseSource->id,
        'status' => 'expired',
        'shown_at' => now()->subHours(2),
        'acted_at' => null,
        'dismissed_at' => null,
        'payload' => [],
    ]);

    // Provide enough unread emails on another source so Spotlight dynamic limit >= 2.
    $unreadSource = Source::factory()->create([
        'source_name' => 'Active Unread Source',
        'source_type' => SourceType::Email,
        'created_at' => now()->subDays(10),
    ]);

    UserSourceSetting::factory()->create([
        'user_id' => $user->id,
        'source_id' => $unreadSource->id,
        'status' => 'active',
        'watchlist_type' => null,
        'created_at' => now()->subDays(10),
    ]);

    for ($i = 0; $i < 16; $i++) {
        ExtractedEmail::factory()->create([
            'user_id' => $user->id,
            'source_id' => $unreadSource->id,
            'subject' => "Unread Candidate {$i}",
            'sent_at' => now()->subHours(25 + $i),
            'read_at' => null,
        ]);
    }

    $scorerMock = Mockery::mock(UpdateScorer::class);
    $scorerMock->shouldReceive('score')
        ->andReturn([
            'ranking' => 92,
            'label' => 92,
            'has_spike' => false,
            'source_age_hours' => 240,
        ]);
    app()->instance(UpdateScorer::class, $scorerMock);

    $ids = array_map(fn ($ref) => (int) $ref->key, app(SpotlightSection::class)->candidates($user));

    expect($ids)->not->toBeEmpty()
        ->and($ids)->not->toContain($readEmail->id);
});

it('still pulls read emails into Spotlight candidates when their Pulse event is unread', function () {
    $user = User::factory()->create(['created_at' => now()->subDays(60)]);

    $activePulseSource = Source::factory()->create([
        'source_name' => 'Active Pulse Source',
        'source_type' => SourceType::Email,
        'created_at' => now()->subDays(10),
    ]);

    UserSourceSetting::factory()->create([
        'user_id' => $user->id,
        'source_id' => $activePulseSource->id,
        'status' => 'active',
        'watchlist_type' => null,
        'created_at' => now()->subDays(10),
    ]);

    $readEmail = ExtractedEmail::factory()->create([
        'user_id' => $user->id,
        'source_id' => $activePulseSource->id,
        'subject' => 'Read Update With Active Pulse',
        'sent_at' => now()->subHours(26),
        'read_at' => now()->subHour(),
    ]);

    PulseEvent::create([
        'user_id' => $user->id,
        'insight_key' => 'burst_activity',
        'source_id' => $activePulseSource->id,
        'status' => 'unread',
        'shown_at' => now()->subHours(2),
        'acted_at' => null,
        'dismissed_at' => null,
        'payload' => [],
    ]);

    $unreadSource = Source::factory()->create([
        'source_name' => 'Active Unread Source',
        'source_type' => SourceType::Email,
        'created_at' => now()->subDays(10),
    ]);

    UserSourceSetting::factory()->create([
        'user_id' => $user->id,
        'source_id' => $unreadSource->id,
        'status' => 'active',
        'watchlist_type' => null,
        'created_at' => now()->subDays(10),
    ]);

    for ($i = 0; $i < 16; $i++) {
        ExtractedEmail::factory()->create([
            'user_id' => $user->id,
            'source_id' => $unreadSource->id,
            'subject' => "Unread Candidate {$i}",
            'sent_at' => now()->subHours(25 + $i),
            'read_at' => null,
        ]);
    }

    $scorerMock = Mockery::mock(UpdateScorer::class);
    $scorerMock->shouldReceive('score')
        ->andReturn([
            'ranking' => 92,
            'label' => 92,
            'has_spike' => false,
            'source_age_hours' => 240,
        ]);
    app()->instance(UpdateScorer::class, $scorerMock);

    $ids = array_map(fn ($ref) => (int) $ref->key, app(SpotlightSection::class)->candidates($user));

    expect($ids)->not->toBeEmpty()
        ->and($ids)->toContain($readEmail->id);
});
