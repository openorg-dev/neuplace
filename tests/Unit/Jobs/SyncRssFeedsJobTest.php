<?php

namespace Tests\Unit\Jobs;

use App\Enums\SourceType;
use App\Exceptions\ExternalServiceException;
use App\Jobs\SyncRssFeedsJob;
use App\Models\Integration;
use App\Models\Source;
use App\Models\User;
use App\Models\UserSourceSetting;
use App\Services\CircuitBreakerService;
use App\Services\RssExtractionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class SyncRssFeedsJobTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
    }

    public function test_sync_rss_feeds_job_has_retry_config(): void
    {
        $job = new SyncRssFeedsJob;
        $this->assertEquals(10, $job->tries);
        $this->assertEquals(3, $job->maxExceptions);
        $this->assertEquals(45, $job->timeout);
        $this->assertEquals([30, 60, 120], $job->backoff());
    }

    public function test_circuit_open_with_repeated_404_does_not_mark_source_inactive(): void
    {
        $source = Source::factory()->create([
            'source_type' => SourceType::Rss,
            'feed_url' => 'https://example.com/feed.xml',
        ]);
        $user = User::factory()->create();
        $setting = UserSourceSetting::factory()->create([
            'user_id' => $user->id,
            'source_id' => $source->id,
            'status' => 'active',
        ]);

        Http::fake([
            'example.com/*' => Http::response('Not Found', 404),
        ]);

        // Return 404 across 5 cycles while opening the domain circuit (and call again while open)
        for ($cycle = 0; $cycle < 5; $cycle++) {
            Cache::forget('cb:rss:example.com:state');
            Cache::put('cb:rss:example.com:consecutive', CircuitBreakerService::CONSECUTIVE_THRESHOLD - 1, 3600);

            (new SyncRssFeedsJob($source))->handle(app(RssExtractionService::class));

            // Circuit is OPEN — subsequent runs should skip and not count
            $this->assertTrue((new CircuitBreakerService('rss:example.com'))->isOpen());
            (new SyncRssFeedsJob($source))->handle(app(RssExtractionService::class));
        }

        $this->assertEquals('active', $setting->fresh()->status);
        $this->assertDatabaseMissing('user_notifications', [
            'user_id' => $user->id,
            'type' => 'source.feed.inactive',
        ]);
    }

    public function test_404s_spanning_less_than_24_hours_do_not_mark_source_inactive(): void
    {
        $source = Source::factory()->create([
            'source_type' => SourceType::Rss,
            'feed_url' => 'https://example.com/feed.xml',
        ]);
        $user = User::factory()->create();
        $setting = UserSourceSetting::factory()->create([
            'user_id' => $user->id,
            'source_id' => $source->id,
            'status' => 'active',
        ]);

        Http::fake([
            'example.com/*' => Http::response('Not Found', 404),
        ]);

        (new SyncRssFeedsJob($source))->handle(app(RssExtractionService::class));
        $this->assertEquals('active', $setting->fresh()->status);

        $this->travel(12)->hours();
        (new SyncRssFeedsJob($source))->handle(app(RssExtractionService::class));
        $this->assertEquals('active', $setting->fresh()->status);

        $this->travel(11)->hours();
        $this->travel(59)->minutes();
        (new SyncRssFeedsJob($source))->handle(app(RssExtractionService::class));
        $this->assertEquals('active', $setting->fresh()->status);

        $this->assertDatabaseMissing('user_notifications', [
            'user_id' => $user->id,
            'type' => 'source.feed.inactive',
        ]);
    }

    public function test_continuous_404s_for_at_least_24_hours_mark_inactive_without_notifying(): void
    {
        $source = Source::factory()->create([
            'source_type' => SourceType::Rss,
            'feed_url' => 'https://example.com/feed.xml',
        ]);
        $userA = User::factory()->create();
        $userB = User::factory()->create();
        $settingA = UserSourceSetting::factory()->create([
            'user_id' => $userA->id,
            'source_id' => $source->id,
            'status' => 'active',
        ]);
        $settingB = UserSourceSetting::factory()->create([
            'user_id' => $userB->id,
            'source_id' => $source->id,
            'status' => 'active',
        ]);

        Http::fake([
            'example.com/*' => Http::response('Not Found', 404),
        ]);

        // t=0: first 404
        (new SyncRssFeedsJob($source))->handle(app(RssExtractionService::class));
        $this->assertEquals('active', $settingA->fresh()->status);
        $this->assertEquals('active', $settingB->fresh()->status);

        // t=24h: 24 continuous hours elapsed → inactive without sending a notification
        $this->travel(24)->hours();
        (new SyncRssFeedsJob($source))->handle(app(RssExtractionService::class));

        $this->assertEquals('inactive', $settingA->fresh()->status);
        $this->assertEquals('inactive', $settingB->fresh()->status);

        $this->assertDatabaseCount('user_notifications', 0);
    }

    public function test_further_404_cycles_after_marked_inactive_send_no_notifications(): void
    {
        $source = Source::factory()->create([
            'source_type' => SourceType::Rss,
            'feed_url' => 'https://example.com/feed.xml',
        ]);
        $user = User::factory()->create();
        $setting = UserSourceSetting::factory()->create([
            'user_id' => $user->id,
            'source_id' => $source->id,
            'status' => 'active',
        ]);

        Http::fake([
            'example.com/*' => Http::response('Not Found', 404),
        ]);

        (new SyncRssFeedsJob($source))->handle(app(RssExtractionService::class));
        $this->travel(24)->hours();
        (new SyncRssFeedsJob($source))->handle(app(RssExtractionService::class));

        $this->assertEquals('inactive', $setting->fresh()->status);

        // Subsequent 404 cycles must not produce notifications either
        $this->travel(1)->hours();
        (new SyncRssFeedsJob($source))->handle(app(RssExtractionService::class));
        $this->travel(1)->hours();
        (new SyncRssFeedsJob($source))->handle(app(RssExtractionService::class));

        $this->assertEquals('inactive', $setting->fresh()->status);
        $this->assertDatabaseCount('user_notifications', 0);
    }

    public function test_successful_sync_resets_24_hour_dead_source_clock(): void
    {
        $source = Source::factory()->create([
            'source_type' => SourceType::Rss,
            'feed_url' => 'https://example.com/feed.xml',
        ]);
        $user = User::factory()->create();
        $setting = UserSourceSetting::factory()->create([
            'user_id' => $user->id,
            'source_id' => $source->id,
            'status' => 'active',
            'created_at' => now()->subWeek(),
        ]);

        $pubDate = now()->subHour()->toRfc2822String();
        $validXml = '<?xml version="1.0"?><rss version="2.0"><channel><title>Feed</title><link>https://example.com</link>'
            ."<item><title>Post</title><link>https://example.com/1</link><guid>1</guid><pubDate>{$pubDate}</pubDate></item>"
            .'</channel></rss>';

        Http::fake([
            'example.com/*' => Http::sequence()
                ->push('Not Found', 404)
                ->push('Not Found', 404)
                ->push($validXml, 200, ['Content-Type' => 'application/xml'])
                ->push('Not Found', 404)
                ->push('Not Found', 404),
        ]);

        // t=0 ve t=12h: 404
        (new SyncRssFeedsJob($source))->handle(app(RssExtractionService::class));
        $this->travel(12)->hours();
        (new SyncRssFeedsJob($source))->handle(app(RssExtractionService::class));

        // t=20h: successful sync resets the 24h counter
        $this->travel(8)->hours();
        (new SyncRssFeedsJob($source))->handle(app(RssExtractionService::class));

        // t=25h (new first 404) and t=40h (15h after new 404) → must stay active
        $this->travel(5)->hours();
        (new SyncRssFeedsJob($source))->handle(app(RssExtractionService::class));
        $this->travel(15)->hours();
        (new SyncRssFeedsJob($source))->handle(app(RssExtractionService::class));

        $this->assertEquals('active', $setting->fresh()->status);
        $this->assertDatabaseMissing('user_notifications', [
            'user_id' => $user->id,
            'type' => 'source.feed.inactive',
        ]);
    }

    public function test_marking_inactive_notifies_neither_active_nor_already_inactive_users(): void
    {
        $source = Source::factory()->create([
            'source_type' => SourceType::Rss,
            'feed_url' => 'https://example.com/feed.xml',
        ]);
        $activeUser = User::factory()->create();
        $inactiveUser = User::factory()->create();

        $activeSetting = UserSourceSetting::factory()->create([
            'user_id' => $activeUser->id,
            'source_id' => $source->id,
            'status' => 'active',
        ]);
        $inactiveSetting = UserSourceSetting::factory()->create([
            'user_id' => $inactiveUser->id,
            'source_id' => $source->id,
            'status' => 'inactive',
        ]);

        Http::fake([
            'example.com/*' => Http::response('Not Found', 404),
        ]);

        (new SyncRssFeedsJob($source))->handle(app(RssExtractionService::class));
        $this->travel(24)->hours();
        (new SyncRssFeedsJob($source))->handle(app(RssExtractionService::class));

        $this->assertEquals('inactive', $activeSetting->fresh()->status);
        $this->assertEquals('inactive', $inactiveSetting->fresh()->status);

        $this->assertDatabaseCount('user_notifications', 0);
    }

    public function test_paused_youtube_subscriber_stops_the_dead_source_clock(): void
    {
        // Pausing an account stops reading the feed and must reset the dead-source clock
        // so resuming does not immediately mark channels dead.
        $source = Source::factory()->create([
            'source_type' => SourceType::Rss,
            'feed_url' => 'https://www.youtube.com/feeds/videos.xml?channel_id=UCtest',
        ]);
        $user = User::factory()->create();
        $setting = UserSourceSetting::factory()->create([
            'user_id' => $user->id,
            'source_id' => $source->id,
            'status' => 'active',
        ]);
        $integration = Integration::create([
            'user_id' => $user->id,
            'provider' => 'youtube',
            'phase' => Integration::PHASE_DONE,
        ]);

        Http::fake([
            'www.youtube.com/*' => Http::response('Not Found', 404),
        ]);

        // t=0: initial 404 starts the clock
        (new SyncRssFeedsJob($source))->handle(app(RssExtractionService::class));

        // Paused: job returns without reading the feed and resets the clock
        $integration->update(['phase' => Integration::PHASE_PAUSED]);
        $this->travel(1)->hours();
        (new SyncRssFeedsJob($source))->handle(app(RssExtractionService::class));
        $this->assertNotEquals(Source::STATUS_PROCESSING, $source->fresh()->status_meta);

        // Resume a day later, followed by another 404: channel must stay active
        $integration->update(['phase' => Integration::PHASE_DONE]);
        $this->travel(25)->hours();
        (new SyncRssFeedsJob($source))->handle(app(RssExtractionService::class));

        $this->assertEquals('active', $setting->fresh()->status);
    }

    public function test_transient_5xx_errors_do_not_throw_and_increment_circuit_breaker(): void
    {
        foreach ([500, 502, 503] as $status) {
            Cache::flush();

            $source = Source::factory()->create([
                'source_type' => SourceType::Rss,
                'feed_url' => "https://example.com/feed-{$status}.xml",
            ]);
            $user = User::factory()->create();
            UserSourceSetting::factory()->create([
                'user_id' => $user->id,
                'source_id' => $source->id,
                'status' => 'active',
            ]);

            Http::fake([
                'example.com/*' => Http::response('Server Error', $status),
            ]);

            (new SyncRssFeedsJob($source))->handle(app(RssExtractionService::class));

            $this->assertEquals(Source::STATUS_FAILED, $source->fresh()->status_meta);
            $this->assertEquals(1, (new CircuitBreakerService('rss:example.com'))->getConsecutiveFailures());
        }
    }

    public function test_20_consecutive_503_responses_open_the_circuit_breaker(): void
    {
        $source = Source::factory()->create([
            'source_type' => SourceType::Rss,
            'feed_url' => 'https://example.com/feed.xml',
        ]);
        $user = User::factory()->create();
        UserSourceSetting::factory()->create([
            'user_id' => $user->id,
            'source_id' => $source->id,
            'status' => 'active',
        ]);

        Http::fake([
            'example.com/*' => Http::response('Service Unavailable', 503),
        ]);

        $breaker = new CircuitBreakerService('rss:example.com');

        for ($i = 0; $i < CircuitBreakerService::CONSECUTIVE_THRESHOLD; $i++) {
            (new SyncRssFeedsJob($source))->handle(app(RssExtractionService::class));
        }

        $this->assertTrue($breaker->isOpen());
    }

    public function test_408_timeout_and_429_rate_limit_do_not_throw(): void
    {
        $source = Source::factory()->create([
            'source_type' => SourceType::Rss,
            'feed_url' => 'https://example.com/feed.xml',
        ]);
        $user = User::factory()->create();
        UserSourceSetting::factory()->create([
            'user_id' => $user->id,
            'source_id' => $source->id,
            'status' => 'active',
        ]);

        // 408 via ConnectionException (RssExtractionService timeout path)
        Http::fake([
            'example.com/*' => fn () => throw new ConnectionException('Connection timed out'),
        ]);

        (new SyncRssFeedsJob($source))->handle(app(RssExtractionService::class));
        $this->assertEquals(Source::STATUS_FAILED, $source->fresh()->status_meta);
        $this->assertEquals(1, (new CircuitBreakerService('rss:example.com'))->getConsecutiveFailures());

        // 429 Too Many Requests
        Http::fake([
            'example.com/*' => Http::response('Too Many Requests', 429),
        ]);

        (new SyncRssFeedsJob($source))->handle(app(RssExtractionService::class));
        $this->assertEquals(Source::STATUS_FAILED, $source->fresh()->status_meta);
        $this->assertEquals(2, (new CircuitBreakerService('rss:example.com'))->getConsecutiveFailures());
    }

    public function test_403_still_throws_external_service_exception(): void
    {
        $source = Source::factory()->create([
            'source_type' => SourceType::Rss,
            'feed_url' => 'https://example.com/feed.xml',
        ]);
        $user = User::factory()->create();
        UserSourceSetting::factory()->create([
            'user_id' => $user->id,
            'source_id' => $source->id,
            'status' => 'active',
        ]);

        Http::fake([
            'example.com/*' => Http::response('Forbidden', 403),
        ]);

        try {
            (new SyncRssFeedsJob($source))->handle(app(RssExtractionService::class));
            $this->fail('Expected ExternalServiceException for HTTP 403 was not thrown.');
        } catch (ExternalServiceException $e) {
            $this->assertEquals(403, $e->httpStatus);
        }

        $this->assertEquals(Source::STATUS_FAILED, $source->fresh()->status_meta);
        $this->assertEquals(1, (new CircuitBreakerService('rss:example.com'))->getConsecutiveFailures());
    }

    public function test_empty_feed_resets_consecutive_failures_and_clears_dead_source_key(): void
    {
        $source = Source::factory()->create([
            'source_type' => SourceType::Rss,
            'feed_url' => 'https://example.com/feed.xml',
        ]);
        $user = User::factory()->create();
        UserSourceSetting::factory()->create([
            'user_id' => $user->id,
            'source_id' => $source->id,
            'status' => 'active',
        ]);

        $emptyXml = '<?xml version="1.0"?><rss version="2.0"><channel><title>Empty Feed</title><link>https://example.com</link></channel></rss>';

        Http::fake([
            'example.com/*' => Http::sequence()
                ->push('Not Found', 404)
                ->push($emptyXml, 200, ['Content-Type' => 'application/xml']),
        ]);

        $deadSourceKey = "cb:rss:example.com:source:{$source->id}:first_dead_failure_at";
        $breaker = new CircuitBreakerService('rss:example.com');

        // 404: consecutive = 1, dead-source key written
        (new SyncRssFeedsJob($source))->handle(app(RssExtractionService::class));
        $this->assertEquals(1, $breaker->getConsecutiveFailures());
        $this->assertTrue(Cache::has($deadSourceKey));

        // Empty 200: consecutive = 0, dead-source key cleared
        (new SyncRssFeedsJob($source))->handle(app(RssExtractionService::class));
        $this->assertEquals(Source::STATUS_SUCCESS, $source->fresh()->status_meta);
        $this->assertEquals(0, $breaker->getConsecutiveFailures());
        $this->assertFalse(Cache::has($deadSourceKey));
    }

    public function test_transient_failures_followed_by_success_or_empty_feed_reset_counter(): void
    {
        $source = Source::factory()->create([
            'source_type' => SourceType::Rss,
            'feed_url' => 'https://example.com/feed.xml',
        ]);
        $user = User::factory()->create();
        UserSourceSetting::factory()->create([
            'user_id' => $user->id,
            'source_id' => $source->id,
            'status' => 'active',
            'created_at' => now()->subWeek(),
        ]);

        $pubDate = now()->subHour()->toRfc2822String();
        $validXml = '<?xml version="1.0"?><rss version="2.0"><channel><title>Feed</title><link>https://example.com</link>'
            ."<item><title>Post</title><link>https://example.com/1</link><guid>1</guid><pubDate>{$pubDate}</pubDate></item>"
            .'</channel></rss>';
        $emptyXml = '<?xml version="1.0"?><rss version="2.0"><channel><title>Empty</title><link>https://example.com</link></channel></rss>';

        Http::fake([
            'example.com/*' => Http::sequence()
                ->push('Service Unavailable', 503)
                ->push('Service Unavailable', 503)
                ->push($validXml, 200, ['Content-Type' => 'application/xml'])
                ->push('Service Unavailable', 503)
                ->push($emptyXml, 200, ['Content-Type' => 'application/xml']),
        ]);

        $breaker = new CircuitBreakerService('rss:example.com');

        // 503 → 503 → 200 (with items) → counter resets to 0
        (new SyncRssFeedsJob($source))->handle(app(RssExtractionService::class));
        (new SyncRssFeedsJob($source))->handle(app(RssExtractionService::class));
        $this->assertEquals(2, $breaker->getConsecutiveFailures());

        (new SyncRssFeedsJob($source))->handle(app(RssExtractionService::class));
        $this->assertEquals(0, $breaker->getConsecutiveFailures());
        $this->assertEquals(Source::STATUS_SUCCESS, $source->fresh()->status_meta);

        // 503 → empty 200 → counter resets to 0
        (new SyncRssFeedsJob($source))->handle(app(RssExtractionService::class));
        $this->assertEquals(1, $breaker->getConsecutiveFailures());

        (new SyncRssFeedsJob($source))->handle(app(RssExtractionService::class));
        $this->assertEquals(0, $breaker->getConsecutiveFailures());
        $this->assertEquals(Source::STATUS_SUCCESS, $source->fresh()->status_meta);
    }

    public function test_internal_xml_parse_error_throws_without_incrementing_circuit_breaker(): void
    {
        $source = Source::factory()->create([
            'source_type' => SourceType::Rss,
            'feed_url' => 'https://example.com/feed.xml',
        ]);
        $user = User::factory()->create();
        UserSourceSetting::factory()->create([
            'user_id' => $user->id,
            'source_id' => $source->id,
            'status' => 'active',
        ]);

        Http::fake([
            'example.com/*' => Http::response('<not-valid-xml><unclosed>', 200, ['Content-Type' => 'application/xml']),
        ]);

        $breaker = new CircuitBreakerService('rss:example.com');

        try {
            (new SyncRssFeedsJob($source))->handle(app(RssExtractionService::class));
            $this->fail('Expected Exception for malformed XML was not thrown.');
        } catch (\Exception $e) {
            $this->assertNotInstanceOf(ExternalServiceException::class, $e);
        }

        $this->assertEquals(Source::STATUS_FAILED, $source->fresh()->status_meta);
        $this->assertEquals(0, $breaker->getConsecutiveFailures());
    }
}
