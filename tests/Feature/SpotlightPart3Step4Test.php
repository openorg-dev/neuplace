<?php

declare(strict_types=1);

use App\Domain\Updates\SpotlightEngine;
use App\Domain\Updates\UpdateScorer;
use App\Enums\SourceType;
use App\Models\ExtractedEmail;
use App\Models\Source;
use App\Models\User;
use App\Models\UserSourceSetting;
use App\Services\SpikeDetectionService;
use Illuminate\Support\Facades\Cache;

beforeEach(function () {
    Cache::flush();
});

it('excludes unread emails younger than 24 hours from initial Spotlight generation and pending items', function () {
    $user = User::factory()->create(['created_at' => now()->subDays(60)]);
    $source = Source::factory()->create([
        'source_name' => 'Engaged Source',
        'source_type' => SourceType::Email,
        'created_at' => now()->subDays(30),
    ]);

    UserSourceSetting::factory()->create([
        'user_id' => $user->id,
        'source_id' => $source->id,
        'status' => 'active',
        'is_favorite' => true,
        'created_at' => now()->subDays(30),
    ]);

    // Build strong engagement history (>= 65 label_score)
    for ($i = 0; $i < 10; $i++) {
        ExtractedEmail::factory()->create([
            'user_id' => $user->id,
            'source_id' => $source->id,
            'subject' => "Read History {$i}",
            'sent_at' => now()->subDays(20 + $i),
            'read_at' => now()->subDays(19 + $i),
        ]);
    }

    // Fresh unread email (< 24h old)
    $freshEmail = ExtractedEmail::factory()->create([
        'user_id' => $user->id,
        'source_id' => $source->id,
        'subject' => 'Too Fresh For Spotlight',
        'sent_at' => now()->subHours(12),
        'read_at' => null,
    ]);

    $engine = app(SpotlightEngine::class);
    $initial = $engine->spotlight($user->id);

    expect($initial['items'])->toBe([])
        ->and($initial['ids'])->not->toContain($freshEmail->id);

    // Another < 24h email arrives -> still excluded from pending items
    ExtractedEmail::factory()->create([
        'user_id' => $user->id,
        'source_id' => $source->id,
        'subject' => 'Still Too Fresh',
        'sent_at' => now()->subMinutes(30),
        'read_at' => null,
    ]);

    $afterPoll = $engine->spotlight($user->id);
    expect($afterPoll['pending_count'] ?? 0)->toBe(0);
});

it('includes 25h-10d missed emails from engaged sources via label_score without going empty and orders by ranking', function () {
    $user = User::factory()->create(['created_at' => now()->subDays(60)]);

    $source25h = Source::factory()->create([
        'source_name' => 'Fresher Missed Source',
        'source_type' => SourceType::Email,
        'created_at' => now()->subDays(40),
    ]);
    $source10d = Source::factory()->create([
        'source_name' => 'Older Missed Source',
        'source_type' => SourceType::Email,
        'created_at' => now()->subDays(40),
    ]);

    foreach ([$source25h, $source10d] as $src) {
        UserSourceSetting::factory()->create([
            'user_id' => $user->id,
            'source_id' => $src->id,
            'status' => 'active',
            'is_favorite' => false,
            'created_at' => now()->subDays(40),
        ]);

        // 15 read emails out of 16 total -> ~93.75% read rate, high volume -> label_score > 70
        for ($i = 0; $i < 15; $i++) {
            ExtractedEmail::factory()->create([
                'user_id' => $user->id,
                'source_id' => $src->id,
                'subject' => "History {$src->id}-{$i}",
                'sent_at' => now()->subDays(35 + $i),
                'read_at' => now()->subDays(34 + $i),
            ]);
        }
    }

    $olderMissed = ExtractedEmail::factory()->create([
        'user_id' => $user->id,
        'source_id' => $source10d->id,
        'subject' => 'Missed 10 Days Ago',
        'sent_at' => now()->subDays(10),
        'read_at' => null,
    ]);

    $fresherMissed = ExtractedEmail::factory()->create([
        'user_id' => $user->id,
        'source_id' => $source25h->id,
        'subject' => 'Missed 25 Hours Ago',
        'sent_at' => now()->subHours(25),
        'read_at' => null,
    ]);

    // Use real UpdateScorer (no mock)
    $result = app(SpotlightEngine::class)->spotlight($user->id);

    expect($result['ids'])->toBe([$fresherMissed->id, $olderMissed->id])
        ->and($result['items'])->toHaveCount(2)
        ->and($result['items'][0]['label'])->toBe('important')
        ->and($result['items'][1]['label'])->toBe('important');
});

it('surfaces a pending item when an unread email crosses the 24h threshold after snapshot generation', function () {
    $user = User::factory()->create(['created_at' => now()->subDays(60)]);
    $source = Source::factory()->create([
        'source_name' => 'Crossing Source',
        'source_type' => SourceType::Email,
        'created_at' => now()->subDays(40),
    ]);

    UserSourceSetting::factory()->create([
        'user_id' => $user->id,
        'source_id' => $source->id,
        'status' => 'active',
        'is_favorite' => false,
        'created_at' => now()->subDays(40),
    ]);

    for ($i = 0; $i < 15; $i++) {
        ExtractedEmail::factory()->create([
            'user_id' => $user->id,
            'source_id' => $source->id,
            'subject' => "History {$i}",
            'sent_at' => now()->subDays(35 + $i),
            'read_at' => now()->subDays(34 + $i),
        ]);
    }

    // Sent 23h ago: not eligible at T0
    $crossingEmail = ExtractedEmail::factory()->create([
        'user_id' => $user->id,
        'source_id' => $source->id,
        'subject' => 'Crosses 24h Later',
        'sent_at' => now()->subHours(23),
        'read_at' => null,
    ]);

    $engine = app(SpotlightEngine::class);
    $initial = $engine->spotlight($user->id);
    expect($initial['items'])->toBe([]);

    // Advance 2 hours (now at T0 + 2h): crossingEmail is now 25h old (crossed 24h since T0)
    $this->travel(2)->hours();

    // Another email sent 23h after the first (now 2h old) must still be excluded
    ExtractedEmail::factory()->create([
        'user_id' => $user->id,
        'source_id' => $source->id,
        'subject' => 'Still Under 24h',
        'sent_at' => now()->subHours(2),
        'read_at' => null,
    ]);

    $afterCross = $engine->spotlight($user->id);
    expect($afterCross['pending_count'])->toBe(1)
        ->and($afterCross['pending_items'])->toHaveCount(1)
        ->and($afterCross['pending_items'][0]['id'])->toBe($crossingEmail->id);
});

it('never produces a spiking label or spike bonus in Spotlight', function () {
    $user = User::factory()->create(['created_at' => now()->subDays(60)]);
    $source = Source::factory()->create([
        'source_name' => 'Low Engagement Spiking Source',
        'source_type' => SourceType::Email,
        'created_at' => now()->subDays(40),
    ]);

    UserSourceSetting::factory()->create([
        'user_id' => $user->id,
        'source_id' => $source->id,
        'status' => 'active',
        'is_favorite' => false,
        'created_at' => now()->subDays(40),
    ]);

    // Low engagement (0 read out of 5) -> label_score < 65
    for ($i = 0; $i < 5; $i++) {
        ExtractedEmail::factory()->create([
            'user_id' => $user->id,
            'source_id' => $source->id,
            'subject' => "Unread {$i}",
            'sent_at' => now()->subDays(25 + $i),
            'read_at' => null,
        ]);
    }

    $spikeMock = Mockery::mock(SpikeDetectionService::class);
    $spikeMock->shouldNotReceive('getSpikingSourceIds');
    app()->instance(SpikeDetectionService::class, $spikeMock);

    $engine = app(SpotlightEngine::class);
    $initial = $engine->spotlight($user->id);
    expect($initial['items'])->toBe([]);

    // Even if a new email crosses 24h, SpikeDetectionService is not called and no spiking label is assigned
    ExtractedEmail::factory()->create([
        'user_id' => $user->id,
        'source_id' => $source->id,
        'subject' => 'Crosses 24h Low Engagement',
        'sent_at' => now()->subHours(23),
        'read_at' => null,
    ]);
    $this->travel(2)->hours();

    $afterCross = $engine->spotlight($user->id);
    expect($afterCross['pending_count'] ?? 0)->toBe(0);

    // And UpdateScorer never applies a spike bonus
    $scorer = new UpdateScorer;
    $withSpike = $scorer->score(['sent_at' => now()->subHours(25), 'has_spike' => true], ['base_engagement' => 40]);
    $withoutSpike = $scorer->score(['sent_at' => now()->subHours(25), 'has_spike' => false], ['base_engagement' => 40]);
    expect($withSpike['has_spike'])->toBeFalse()
        ->and($withSpike['ranking'])->toBe($withoutSpike['ranking']);
});
