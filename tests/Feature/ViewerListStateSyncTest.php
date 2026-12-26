<?php

namespace Tests\Feature;

use App\Livewire\GlobalDisableHandler;
use App\Livewire\GlobalFavoriteHandler;
use App\Livewire\GlobalMarkReadHandler;
use App\Livewire\GlobalWatchlistHandler;
use App\Livewire\Sources\ViewerList;
use App\Models\ExtractedEmail;
use App\Models\Source;
use App\Models\User;
use App\Models\UserSourceSetting;
use App\Services\Pulse\DTO\GlobalMetrics;
use App\Services\Pulse\DTO\SourceMetrics;
use App\Services\Pulse\EmailMetricsAggregator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class ViewerListStateSyncTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Mocks the EmailMetricsAggregator to prevent MySQL-specific SQLite syntax errors.
     */
    protected function mockMetricsAggregator(int $sourceId, int $unreadCount = 0): void
    {
        $mock = \Mockery::mock(EmailMetricsAggregator::class);
        $mock->shouldReceive('aggregate')
            ->andReturnUsing(function () use ($sourceId, $unreadCount) {
                $dbUnreadCount = ExtractedEmail::where('source_id', $sourceId)
                    ->whereNull('read_at')
                    ->whereNull('deleted_at')
                    ->count();

                $count = ExtractedEmail::where('source_id', $sourceId)->whereNull('deleted_at')->exists()
                    ? $dbUnreadCount
                    : $unreadCount;

                return [
                    'sources' => collect([
                        new SourceMetrics(
                            sourceId: $sourceId,
                            totalCount: $count,
                            readCount: 0,
                            unreadCount: $count,
                            engagedCount: 0,
                            reminderCount: 0,
                            lastSent: now(),
                            firstSeen: now()->subDays(5),
                            lastBeforeToday: now()->subDays(1),
                            todayCount: 0,
                            last24hCount: 0,
                            engagementScore7d: 0,
                            unreadHighValueCount: 0
                        ),
                    ]),
                    'global' => new GlobalMetrics(
                        totalEmails: $count,
                        unreadCount: $count,
                        savedCount: 0,
                        forgottenSavedCount: 0,
                        todayTotal: 0,
                        activeRemindersCount: 0,
                        engagedCount7d: 0,
                        youtubePendingCount: 0,
                        youtubeDiscoveredNames: [],
                        youtubeRemainingCount: 0
                    ),
                ];
            });

        $this->app->instance(EmailMetricsAggregator::class, $mock);
    }

    /**
     * Test viewer list initial state sync
     */
    public function test_viewer_list_initial_state_sync(): void
    {
        $user = User::factory()->create();
        $source = Source::factory()->create();

        UserSourceSetting::create([
            'user_id' => $user->id,
            'source_id' => $source->id,
            'is_favorite' => true,
            'status' => 'active', // is_disabled = false
            'watchlist_type' => 'all',
        ]);

        // Set unread updates count to 5
        ExtractedEmail::factory()->count(5)->create([
            'user_id' => $user->id,
            'source_id' => $source->id,
            'read_at' => null,
        ]);

        $this->mockMetricsAggregator($source->id, 5);

        $this->actingAs($user);

        // Mount/Test the ViewerList component for this source
        $test = Livewire::test(ViewerList::class, ['sourceId' => $source->id]);

        // Assert that the component's $this->source array correctly contains these states
        $sourceData = $test->get('source');

        $this->assertIsArray($sourceData);
        $this->assertEquals($source->id, $sourceData['id']);
        $this->assertTrue($sourceData['is_favorite']);
        $this->assertFalse($sourceData['is_disabled']);
        $this->assertEquals('all', $sourceData['watchlist_type']);
        $this->assertEquals(5, $sourceData['metrics']['unread_count']);
    }

    /**
     * Test viewer list interactive toggle favorite
     */
    public function test_viewer_list_interactive_toggle_favorite(): void
    {
        $user = User::factory()->create();
        $source = Source::factory()->create();

        UserSourceSetting::create([
            'user_id' => $user->id,
            'source_id' => $source->id,
            'is_favorite' => false,
            'status' => 'active',
        ]);

        $this->mockMetricsAggregator($source->id, 0);

        $this->actingAs($user);

        // Mount the ViewerList component
        $test = Livewire::test(ViewerList::class, ['sourceId' => $source->id]);

        // Dispatch the toggle-favorite event via Livewire to the global handler component
        Livewire::test(GlobalFavoriteHandler::class)
            ->dispatch('toggle-favorite', sourceId: $source->id)
            ->assertDispatched('business.list.status.changed');

        // Assert that the favorite status is toggled in the database
        $this->assertTrue(UserSourceSetting::where('user_id', $user->id)->where('source_id', $source->id)->first()->is_favorite);

        // Emulate the business.list.status.changed event being handled by the component
        $test->dispatch('business.list.status.changed');

        // Assert that the component refreshed its state
        $sourceData = $test->get('source');
        $this->assertTrue($sourceData['is_favorite']);
    }

    /**
     * Test viewer list interactive toggle watchlist
     */
    public function test_viewer_list_interactive_toggle_watchlist(): void
    {
        $user = User::factory()->create();
        $source = Source::factory()->create();

        UserSourceSetting::create([
            'user_id' => $user->id,
            'source_id' => $source->id,
            'watchlist_type' => null,
            'status' => 'active',
        ]);

        $this->mockMetricsAggregator($source->id, 0);

        $this->actingAs($user);

        // Mount the ViewerList component
        $test = Livewire::test(ViewerList::class, ['sourceId' => $source->id]);

        // Dispatch the toggle-watchlist event via Livewire to the global handler component
        Livewire::test(GlobalWatchlistHandler::class)
            ->dispatch('toggle-watchlist', sourceId: $source->id)
            ->assertDispatched('business.list.status.changed');

        // Assert that the watchlist status is toggled in the database
        $this->assertEquals('all', UserSourceSetting::where('user_id', $user->id)->where('source_id', $source->id)->first()->watchlist_type);

        // Emulate the business.list.status.changed event being handled by the component
        $test->dispatch('business.list.status.changed');

        // Assert that the component refreshed its state
        $sourceData = $test->get('source');
        $this->assertEquals('all', $sourceData['watchlist_type']);
    }

    /**
     * Test viewer list interactive toggle disable
     */
    public function test_viewer_list_interactive_toggle_disable(): void
    {
        $user = User::factory()->create();
        $source = Source::factory()->create();

        UserSourceSetting::create([
            'user_id' => $user->id,
            'source_id' => $source->id,
            'status' => 'active',
        ]);

        $this->mockMetricsAggregator($source->id, 0);

        $this->actingAs($user);

        // Mount the ViewerList component
        $test = Livewire::test(ViewerList::class, ['sourceId' => $source->id]);

        // Dispatch the toggle-disable event via Livewire to the global handler component and confirm it
        Livewire::test(GlobalDisableHandler::class)
            ->dispatch('toggle-disable', sourceId: $source->id)
            ->call('confirmDisable')
            ->assertDispatched('business.list.status.changed');

        // Assert that the disable status is toggled in the database
        $this->assertEquals('disabled', UserSourceSetting::where('user_id', $user->id)->where('source_id', $source->id)->first()->status);

        // Emulate the business.list.status.changed event being handled by the component
        $test->dispatch('business.list.status.changed');

        // Assert that the component refreshed its state
        $sourceData = $test->get('source');
        $this->assertTrue($sourceData['is_disabled']);
    }

    /**
     * Test viewer list mark as read
     */
    public function test_viewer_list_mark_as_read(): void
    {
        $user = User::factory()->create();
        $source = Source::factory()->create();

        UserSourceSetting::create([
            'user_id' => $user->id,
            'source_id' => $source->id,
            'status' => 'active',
        ]);

        // Setup unread updates
        ExtractedEmail::factory()->count(3)->create([
            'user_id' => $user->id,
            'source_id' => $source->id,
            'read_at' => null,
        ]);

        $this->mockMetricsAggregator($source->id, 3);

        $this->actingAs($user);

        // Mount the ViewerList component
        $test = Livewire::test(ViewerList::class, ['sourceId' => $source->id]);

        // Dispatch the mark-source-as-read event to the global handler component
        Livewire::test(GlobalMarkReadHandler::class)
            ->dispatch('mark-source-as-read', sourceId: $source->id)
            ->assertDispatched('business.source.marked_read', sourceId: $source->id);

        $test->dispatch('business.source.marked_read', sourceId: $source->id);
        $sourceData = $test->get('source');
        $this->assertEquals(0, $sourceData['metrics']['unread_count']);

        // Verify that updates are marked read
        $this->assertEquals(0, ExtractedEmail::where('user_id', $user->id)->where('source_id', $source->id)->whereNull('read_at')->count());
    }

    public function test_viewer_list_html_rendering_requirements(): void
    {
        $user = User::factory()->create();
        $source = Source::factory()->create();

        UserSourceSetting::create([
            'user_id' => $user->id,
            'source_id' => $source->id,
            'is_favorite' => true,
            'status' => 'active',
            'watchlist_type' => 'all',
        ]);

        $this->mockMetricsAggregator($source->id, 5);

        $this->actingAs($user);

        Livewire::test(ViewerList::class, ['sourceId' => $source->id])
            ->assertSeeHtml('x-ref="loadMoreTrigger"')
            ->assertSee('No updates found for this source.');
    }
}
