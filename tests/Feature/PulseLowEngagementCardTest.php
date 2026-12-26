<?php

declare(strict_types=1);

use App\Livewire\Pulse\PulseFeed;
use App\Models\Source;
use App\Models\User;
use App\Recon\DTO\ReconResult;
use App\Recon\ReconEngine;
use App\Services\Pulse\DTO\GlobalMetrics;
use App\Services\Pulse\DTO\PulseDataset;
use App\Services\Pulse\DTO\SourceMetrics;
use App\Services\Pulse\Presenters\IntelligencePresenter;
use App\Services\Pulse\Providers\GhostingSourceInsight;
use Livewire\Livewire;

it('renders the Low Engagement ghosting card from language strings with no raw pulse keys', function () {
    $user = User::factory()->create();
    $source = Source::factory()->create(['source_name' => 'Quiet Digest']);

    $metrics = new SourceMetrics(
        sourceId: $source->id,
        totalCount: 20,
        readCount: 1,
        unreadCount: 19,
        engagedCount: 0,
        reminderCount: 0,
        lastSent: now(),
        firstSeen: now()->subDays(30),
        lastBeforeToday: null,
        todayCount: 0,
        last24hCount: 0,
    );

    $dataset = new PulseDataset(
        sources: collect([$metrics]),
        global: new GlobalMetrics(0, 0, 0, 0, 0, 0, 0),
        pulseEvents: collect(),
        sourcesMeta: collect([$source]),
    );

    $insight = (new GhostingSourceInsight)->evaluate($user, $dataset);
    expect($insight)->not->toBeNull();

    $formatted = app(IntelligencePresenter::class)->format($insight);

    expect($insight->title)->toBe('Low Engagement')
        ->and($formatted['title'])->toBe('Low Engagement')
        ->and($formatted['full_sentence'])->not->toContain('pulse.')
        ->and($formatted['rationale'])->not->toContain('pulse.')
        ->and($formatted['rationale'])->not->toContain(':rate')
        ->and($formatted['rationale'])->toContain('5');

    $this->mock(ReconEngine::class, function ($mock) use ($insight) {
        $mock->shouldReceive('runModule')
            ->with('pulse', Mockery::any(), Mockery::any())
            ->andReturn(new ReconResult(
                module: 'pulse',
                signals: [$insight],
                resolvedAt: now()->toIso8601String(),
            ));
    });

    $expectedDescription = __('pulse.source.ghosting');
    $expectedRationale = __('pulse.source.rationale.behavior.ghosting', ['rate' => 5]);

    expect($expectedDescription)->not->toBe('pulse.source.ghosting')
        ->and($expectedRationale)->not->toBe('pulse.source.rationale.behavior.ghosting')
        ->and($expectedRationale)->toContain('5');

    $component = Livewire::actingAs($user)
        ->test(PulseFeed::class)
        ->assertSee($source->source_name)
        ->assertSee($expectedDescription)
        ->assertDontSee('pulse.');

    $renderedInsight = $component->get('pulseInsights')[0] ?? [];

    expect($renderedInsight['meta']['description'] ?? '')->toContain($expectedRationale)
        ->and($renderedInsight['meta']['description'] ?? '')->not->toContain('pulse.');
});
