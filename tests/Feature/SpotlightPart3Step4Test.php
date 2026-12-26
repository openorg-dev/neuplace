<?php

declare(strict_types=1);

use App\Cache\FeedSnapshotCache;
use App\Domain\Feed\FeedContext;
use App\Domain\Feed\FeedSnapshotService;
use App\Domain\Feed\Spotlight\SpotlightSection;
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

/**
 * Page entry for Spotlight with a limit that is not the bottleneck.
 *
 * @return array<string, mixed>
 */
function spotlightEntry(User $user): array
{
    return app(FeedSnapshotService::class)->enter($user, app(SpotlightSection::class), new FeedContext(unreadCount: 60));
}

/**
 * A background poll (after the quiet period): recompute what waits behind the banner, then read the view.
 *
 * @return array<string, mixed>
 */
function spotlightPoll(User $user): array
{
    test()->travel(31)->minutes();
    $service = app(FeedSnapshotService::class);
    $section = app(SpotlightSection::class);
    $context = new FeedContext(unreadCount: 60);
    $service->refresh($user, $section, $context);

    return $service->view($user, $section, $context);
}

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

    $initial = spotlightEntry($user);

    expect($initial['cards'])->toBe([])
        ->and(FeedSnapshotCache::get($user->id, 'spotlight')['seen'])->not->toContain((string) $freshEmail->id);

    // Another < 24h email arrives -> still excluded from pending items
    ExtractedEmail::factory()->create([
        'user_id' => $user->id,
        'source_id' => $source->id,
        'subject' => 'Still Too Fresh',
        'sent_at' => now()->subMinutes(30),
        'read_at' => null,
    ]);

    $afterPoll = spotlightPoll($user);
    expect($afterPoll['pending_count'])->toBe(0);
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
    $result = spotlightEntry($user);

    expect(collect($result['cards'])->pluck('id')->all())->toBe([$fresherMissed->id, $olderMissed->id])
        ->and($result['cards'])->toHaveCount(2)
        ->and($result['cards'][0]['label'])->toBe('important')
        ->and($result['cards'][1]['label'])->toBe('important');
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

    $initial = spotlightEntry($user);
    expect($initial['cards'])->toBe([]);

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

    $afterCross = spotlightPoll($user);
    expect($afterCross['pending_count'])->toBe(1)
        ->and(array_column(FeedSnapshotCache::get($user->id, 'spotlight')['pending'], 'key'))->toBe([(string) $crossingEmail->id]);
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

    $initial = spotlightEntry($user);
    expect($initial['cards'])->toBe([]);

    // Even if a new email crosses 24h, SpikeDetectionService is not called and no spiking label is assigned
    ExtractedEmail::factory()->create([
        'user_id' => $user->id,
        'source_id' => $source->id,
        'subject' => 'Crosses 24h Low Engagement',
        'sent_at' => now()->subHours(23),
        'read_at' => null,
    ]);
    $this->travel(2)->hours();

    $afterCross = spotlightPoll($user);
    expect($afterCross['pending_count'])->toBe(0);

    // And UpdateScorer never applies a spike bonus
    $scorer = new UpdateScorer;
    $withSpike = $scorer->score(['sent_at' => now()->subHours(25), 'has_spike' => true], ['base_engagement' => 40]);
    $withoutSpike = $scorer->score(['sent_at' => now()->subHours(25), 'has_spike' => false], ['base_engagement' => 40]);
    expect($withSpike['has_spike'])->toBeFalse()
        ->and($withSpike['ranking'])->toBe($withoutSpike['ranking']);
});
