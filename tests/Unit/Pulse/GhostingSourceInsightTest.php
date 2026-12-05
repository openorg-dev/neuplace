<?php

namespace Tests\Unit\Pulse;

use App\Models\Source;
use App\Models\User;
use App\Services\Pulse\DTO\GlobalMetrics;
use App\Services\Pulse\DTO\PulseDataset;
use App\Services\Pulse\DTO\SourceMetrics;
use App\Services\Pulse\Providers\GhostingSourceInsight;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class GhostingSourceInsightTest extends TestCase
{
    use RefreshDatabase;

    public function test_eligibility_fails_if_less_than_14_days()
    {
        $user = User::factory()->create();
        $source = Source::factory()->create();

        $metrics = new SourceMetrics(
            sourceId: $source->id,
            totalCount: 20,
            readCount: 0,
            unreadCount: 20,
            engagedCount: 0,
            reminderCount: 0,
            lastSent: now(),
            firstSeen: now()->subDays(10), // Less than 14 days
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

        $provider = new GhostingSourceInsight;
        $insight = $provider->evaluate($user, $dataset);

        $this->assertNull($insight);
    }

    public function test_eligibility_fails_if_less_than_10_emails()
    {
        $user = User::factory()->create();
        $source = Source::factory()->create();

        $metrics = new SourceMetrics(
            sourceId: $source->id,
            totalCount: 5, // Less than 10
            readCount: 0,
            unreadCount: 5,
            engagedCount: 0,
            reminderCount: 0,
            lastSent: now(),
            firstSeen: now()->subDays(20),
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

        $provider = new GhostingSourceInsight;
        $insight = $provider->evaluate($user, $dataset);

        $this->assertNull($insight);
    }

    public function test_valid_signal_generated_for_ghosting()
    {
        $user = User::factory()->create();
        $source = Source::factory()->create();

        $metrics = new SourceMetrics(
            sourceId: $source->id,
            totalCount: 100,
            readCount: 5, // 5% read rate (< 10%)
            unreadCount: 95,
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

        $provider = new GhostingSourceInsight;
        $insight = $provider->evaluate($user, $dataset);

        $this->assertNotNull($insight);
        $this->assertEquals('ghosting_source', $insight->key);
        $this->assertEquals(65, $insight->score);
        $this->assertEquals(5, $insight->rationale_meta['rate']);
    }
}
