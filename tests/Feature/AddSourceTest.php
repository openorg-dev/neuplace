<?php

namespace Tests\Feature;

use App\Enums\SourceType;
use App\Livewire\Sources\Modals\Add;
use App\Models\Source;
use App\Models\User;
use App\Models\UserSourceSetting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Livewire\Livewire;
use Tests\TestCase;

class AddSourceTest extends TestCase
{
    use RefreshDatabase;

    public function test_rate_limits_rss_source_addition(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        Http::fake([
            '*' => Http::response('<rss version="2.0"><channel><title>Test</title><link>http://test.com</link></channel></rss>', 200, ['Content-Type' => 'application/xml']),
        ]);

        for ($i = 1; $i <= 5; $i++) {
            Livewire::test(Add::class)
                ->set('newRssUrl', "https://example{$i}.com/feed.xml")
                ->call('addRssSource')
                ->assertHasNoErrors();
        }

        Livewire::test(Add::class)
            ->set('newRssUrl', 'https://example6.com/feed.xml')
            ->call('addRssSource')
            ->assertHasErrors(); // RateLimitException -> Livewire error
    }

    public function test_user_cannot_exceed_max_rss_sources(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        config(['integrations.rss.limits.max_sources_per_user' => 2]);

        $source1 = Source::factory()->create(['source_type' => SourceType::Rss]);
        UserSourceSetting::factory()->create(['user_id' => $user->id, 'source_id' => $source1->id]);

        $source2 = Source::factory()->create(['source_type' => SourceType::Rss]);
        UserSourceSetting::factory()->create(['user_id' => $user->id, 'source_id' => $source2->id]);

        Livewire::test(Add::class)
            ->set('newRssUrl', 'https://example3.com/feed.xml')
            ->call('addRssSource')
            ->assertHasErrors('newRssUrl');
    }

    public function test_failed_pre_flight_fetch_logs_the_underlying_reason(): void
    {
        $this->actingAs(User::factory()->create());
        Log::spy();

        Http::fake(['*' => Http::response('Forbidden', 403)]);

        Livewire::test(Add::class)
            ->set('newRssUrl', 'https://example.com/feed.xml')
            ->call('addRssSource')
            ->assertHasErrors('newRssUrl');

        Log::shouldHaveReceived('warning')
            ->withArgs(fn (string $message, array $context) => str_contains($message, 'Pre-flight fetch failed')
                && $context['url'] === 'https://example.com/feed.xml'
                && str_contains($context['error'], 'Status: 403'))
            ->once();

        $this->assertDatabaseMissing('sources', ['feed_url' => 'https://example.com/feed.xml']);
    }
}
