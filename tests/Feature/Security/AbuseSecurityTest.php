<?php

namespace Tests\Feature\Security;

use App\Enums\SourceType;
use App\Jobs\SyncRssFeedsJob;
use App\Livewire\Sources\Modals\Add;
use App\Models\ExtractedEmail;
use App\Models\Source;
use App\Models\User;
use App\Models\UserSourceSetting;
use App\Support\EmailRenderUrl;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Livewire;
use Tests\TestCase;

class AbuseSecurityTest extends TestCase
{
    use RefreshDatabase;

    protected $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::factory()->create();
    }

    public function test_rate_limits_on_demand_fetches()
    {
        $source = Source::factory()->create();

        // Clear rate limiter first
        RateLimiter::clear("privacy_render:{$this->user->id}");

        for ($i = 0; $i < 20; $i++) {
            $email = ExtractedEmail::factory()->create([
                'user_id' => $this->user->id,
                'source_id' => $source->id,
                'body' => null,
                'message_id' => 'gmail:test-message-'.$i,
            ]);
            $url = EmailRenderUrl::generate($email, $this->user->id);
            $response = $this->get($url);
            $response->assertStatus(200);
        }

        // 21st request should fail
        $email21 = ExtractedEmail::factory()->create([
            'user_id' => $this->user->id,
            'source_id' => $source->id,
            'body' => null,
            'message_id' => 'gmail:test-message-21',
        ]);
        $url21 = EmailRenderUrl::generate($email21, $this->user->id);
        $response21 = $this->get($url21);
        $response21->assertStatus(429);
    }

    public function test_render_endpoint_per_user_rate_limit()
    {
        $source = Source::factory()->create();
        $email = ExtractedEmail::factory()->create([
            'user_id' => $this->user->id,
            'source_id' => $source->id,
            'body' => 'Existing content',
            'message_id' => 'gmail:test',
        ]);

        RateLimiter::clear("email_render:{$this->user->id}");

        $url = EmailRenderUrl::generate($email, $this->user->id);

        for ($i = 0; $i < 60; $i++) {
            $response = $this->get($url);
            $response->assertStatus(200);
        }

        // 61st request should fail
        $response61 = $this->get($url);
        $response61->assertStatus(429);
    }

    public function test_sync_rss_job_is_unique_per_source()
    {
        $source = Source::factory()->create();
        $job1 = new SyncRssFeedsJob($source);
        $job2 = new SyncRssFeedsJob($source);

        $this->assertEquals('rss_sync_source_'.$source->id, $job1->uniqueId());
        $this->assertEquals('rss_sync_source_'.$source->id, $job2->uniqueId());
        $this->assertEquals(1800, $job1->uniqueFor());
    }

    public function test_rss_max_sources_per_user_is_enforced()
    {
        Config::set('integrations.rss.limits.max_sources_per_user', 5);

        for ($i = 0; $i < 5; $i++) {
            $source = Source::factory()->create(['source_type' => SourceType::Rss]);
            UserSourceSetting::create([
                'user_id' => $this->user->id,
                'source_id' => $source->id,
                'status' => 'active',
                'custom_name' => 'Test',
                'custom_domain' => 'test.com',
            ]);
        }

        $newSourceUrl = 'https://example.com/feed';
        Livewire::actingAs($this->user)
            ->test(Add::class)
            ->set('newRssUrl', $newSourceUrl)
            ->call('addRssSource')
            ->assertHasErrors(['newRssUrl']);
    }

    public function test_rss_source_cap_reads_from_env()
    {
        $this->assertNotNull(config('integrations.rss.limits.max_sources_per_user'));
        $this->assertIsInt(config('integrations.rss.limits.max_sources_per_user'));
    }
}
