<?php

declare(strict_types=1);

use App\Domain\Feed\FeedContext;
use App\Domain\Feed\FeedSnapshotService;
use App\Domain\Feed\Spotlight\SpotlightSection;
use App\Domain\Updates\SpotlightEngine;
use App\Domain\Updates\UpdateScorer;
use App\Enums\SourceType;
use App\Livewire\UserUpdates;
use App\Models\ExtractedEmail;
use App\Models\Source;
use App\Models\User;
use App\Models\UserSourceSetting;
use Illuminate\Support\Facades\Cache;
use Livewire\Livewire;

it('shows the Spotlight refresh label without a count when pending items exist', function () {
    $user = User::factory()->create(['created_at' => now()->subDays(60)]);
    $source = Source::factory()->create(['source_name' => 'Daily Brief']);

    $component = Livewire::actingAs($user)
        ->test(UserUpdates::class)
        ->call('loadFeeds')
        ->set('spotlight', [
            [
                'id' => 101,
                'type' => 'update',
                'source_id' => $source->id,
                'source_name' => $source->source_name,
                'subject' => 'Spotlight Headline',
                'read_at' => null,
            ],
        ])
        ->set('spotlightPendingCount', 4);

    $component->assertSee('New items available');

    $html = $component->html();
    preg_match('/<button\b[^>]*>.*?New items available.*?<\/button>/is', $html, $matches);

    expect($matches)->not->toBeEmpty();

    $buttonText = trim(preg_replace('/\s+/', ' ', strip_tags($matches[0])));

    expect($buttonText)->toContain('New items available')
        ->and($buttonText)->not->toMatch('/\d/');
});

it('caps Spotlight at 4 cards when more than 50 unread and 6+ candidates exist', function () {
    Cache::flush();

    $user = User::factory()->create(['created_at' => now()->subDays(60)]);
    $sources = Source::factory()->count(8)->create([
        'source_type' => SourceType::Email,
        'created_at' => now()->subDays(10),
    ]);

    foreach ($sources as $index => $source) {
        UserSourceSetting::factory()->create([
            'user_id' => $user->id,
            'source_id' => $source->id,
            'status' => 'active',
            'watchlist_type' => null,
            'created_at' => now()->subDays(10),
        ]);

        // 7 unread emails per source = 56 unread (> 50) across 8 candidate sources.
        for ($i = 0; $i < 7; $i++) {
            ExtractedEmail::factory()->create([
                'user_id' => $user->id,
                'source_id' => $source->id,
                'subject' => "Candidate {$index}-{$i}",
                'sent_at' => now()->subHours(25 + ($index * 7) + $i),
                'read_at' => null,
            ]);
        }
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

    $engine = app(SpotlightEngine::class);
    $view = app(FeedSnapshotService::class)->enter($user, app(SpotlightSection::class), new FeedContext(unreadCount: 56));

    // Eight sources, one pick each: the list is cut to four.
    expect($view['cards'])->toHaveCount(4)
        ->and(collect($view['cards'])->pluck('source_id')->unique())->toHaveCount(4)
        ->and($engine->getDynamicLimit(14))->toBe(0)
        ->and($engine->getDynamicLimit(30))->toBe(2)
        ->and($engine->getDynamicLimit(50))->toBe(3)
        ->and($engine->getDynamicLimit(51))->toBe(4);
});
