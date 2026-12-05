<?php

namespace Tests\Unit\Pulse;

use App\Models\User;
use App\Services\Pulse\DTO\GlobalMetrics;
use App\Services\Pulse\DTO\PulseDataset;
use App\Services\Pulse\Providers\ActiveReminderInsight;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ActiveReminderInsightTest extends TestCase
{
    use RefreshDatabase;

    public function test_returns_null_if_no_active_reminders()
    {
        $user = User::factory()->create();

        $dataset = new PulseDataset(
            sources: collect(),
            global: new GlobalMetrics(
                totalEmails: 100,
                unreadCount: 10,
                savedCount: 5,
                forgottenSavedCount: 0,
                todayTotal: 0,
                activeRemindersCount: 0, // No reminders
                engagedCount7d: 0
            ),
            pulseEvents: collect(),
            sourcesMeta: collect(),
        );

        $provider = new ActiveReminderInsight;
        $insight = $provider->evaluate($user, $dataset);

        $this->assertNull($insight);
    }

    public function test_returns_insight_if_has_active_reminders()
    {
        $user = User::factory()->create();

        $dataset = new PulseDataset(
            sources: collect(),
            global: new GlobalMetrics(
                totalEmails: 100,
                unreadCount: 10,
                savedCount: 5,
                forgottenSavedCount: 0,
                todayTotal: 0,
                activeRemindersCount: 3, // Has reminders
                engagedCount7d: 0
            ),
            pulseEvents: collect(),
            sourcesMeta: collect(),
        );

        $provider = new ActiveReminderInsight;
        $insight = $provider->evaluate($user, $dataset);

        $this->assertNotNull($insight);
        $this->assertEquals('active_reminder', $insight->key);
        $this->assertEquals(82, $insight->score);
        $this->assertEquals(3, $insight->description_meta['count']);
        $this->assertFalse($insight->hasSource);
    }
}
