<?php

namespace Tests\Unit\Pulse;

use App\Models\Source;
use App\Models\User;
use App\Services\Pulse\DTO\GlobalMetrics;
use App\Services\Pulse\DTO\PulseDataset;
use App\Services\Pulse\DTO\SourceMetrics;
use App\Services\Pulse\Presenters\IntelligencePresenter;
use App\Services\Pulse\Providers\UnreadOverloadInsight;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class UnreadOverloadInsightTest extends TestCase
{
    use RefreshDatabase;

    public function test_returns_null_if_under_threshold()
    {
        $user = User::factory()->create();
        $source = Source::factory()->create();

        $metrics = new SourceMetrics(
            sourceId: $source->id,
            totalCount: 100,
            readCount: 85,
            unreadCount: 15, // Less than default 20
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

        $provider = new UnreadOverloadInsight;
        $insight = $provider->evaluate($user, $dataset);

        $this->assertNull($insight);
    }

    public function test_returns_insight_if_over_threshold()
    {
        $user = User::factory()->create();
        $source = Source::factory()->create();

        $metrics = new SourceMetrics(
            sourceId: $source->id,
            totalCount: 100,
            readCount: 60,
            unreadCount: 40, // Greater than default 20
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

        $provider = new UnreadOverloadInsight;
        $insight = $provider->evaluate($user, $dataset);

        $this->assertNotNull($insight);
        $this->assertEquals('unread_overload', $insight->key);
        $this->assertEquals(72, $insight->score);
        $this->assertEquals(40, $insight->description_meta['count']);
        $this->assertEquals($source->id, $insight->sourceId);

        // The presenter already turns the count into "10+", so the text must not add its own plus.
        $formatted = json_encode(app(IntelligencePresenter::class)->format($insight));
        $this->assertStringContainsString('High unread volume (10+ items)', $formatted);
    }
}
