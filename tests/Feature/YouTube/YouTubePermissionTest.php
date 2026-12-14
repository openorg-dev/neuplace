<?php

use App\Enums\SourceOrigin;
use App\Models\GoogleToken;
use App\Models\Integration;
use App\Models\Source;
use App\Models\User;
use App\Models\UserSourceSetting;
use App\Services\AuthorizationService;
use Illuminate\Support\Facades\Log;
use Livewire\Volt\Volt;
use Mockery\MockInterface;

const GMAIL_SCOPE = 'https://www.googleapis.com/auth/gmail.readonly';
const YOUTUBE_SCOPE = 'https://www.googleapis.com/auth/youtube.readonly';

beforeEach(function () {
    $this->user = User::factory()->create();
    $this->actingAs($this->user);

    $this->requestedScopes = null;
    $this->auth = $this->mock(AuthorizationService::class, function (MockInterface $mock) {
        $mock->shouldReceive('getClient->setIncludeGrantedScopes')->byDefault();
        $mock->shouldReceive('getClient->setState')->byDefault();
        $mock->shouldReceive('getAuthorizationUrl')->andReturnUsing(function (?array $scopes = null) {
            $this->requestedScopes = $scopes;

            return 'https://accounts.google.com/o/oauth2/v2/auth';
        });
    });
});

function integrationFor(User $user, string $provider, string $phase): Integration
{
    return Integration::forceCreate(['user_id' => $user->id, 'provider' => $provider, 'phase' => $phase]);
}

function reconnectGmail(string $grantedScopes): void
{
    test()->get('/google/connect');
    test()->get('/google/callback?'.http_build_query([
        'state' => session('oauth_state'), 'code' => 'code', 'scope' => $grantedScopes,
    ]));
}

it('asks for YouTube again on a Gmail connect only while YouTube is in use', function (?string $phase, array $expected) {
    if ($phase) {
        integrationFor($this->user, 'youtube', $phase);
    }

    $this->get('/google/connect');

    expect($this->requestedScopes)->toBe($expected);
})->with([
    'never connected' => [null, [GMAIL_SCOPE]],
    'connected' => [Integration::PHASE_DONE, [GMAIL_SCOPE, YOUTUBE_SCOPE]],
    'paused' => [Integration::PHASE_PAUSED, [GMAIL_SCOPE, YOUTUBE_SCOPE]],
    'revoked' => [Integration::PHASE_REVOKED, [GMAIL_SCOPE]],
]);

it('follows the YouTube permission through keeping it, losing it and getting it back', function () {
    integrationFor($this->user, 'gmail', Integration::PHASE_DONE);
    integrationFor($this->user, 'youtube', Integration::PHASE_DONE);
    $token = GoogleToken::factory()->create([
        'user_id' => $this->user->id,
        'granted_scopes' => [GMAIL_SCOPE, YOUTUBE_SCOPE],
    ]);
    $this->auth->shouldReceive('fetchAndStoreTokens')->andReturnUsing(fn () => $token->fresh());

    $page = fn () => Volt::test('integrations.google-viewer', ['embedded' => true]);

    $page()->assertDontSee('Permission needed')->assertDontSee('Reconnect');

    // Gmail reconnected with both permissions accepted.
    reconnectGmail(GMAIL_SCOPE.' '.YOUTUBE_SCOPE);
    $page()->assertDontSee('Permission needed')->assertDontSee('Reconnect');

    // Gmail reconnected, YouTube left unticked on Google's screen.
    reconnectGmail(GMAIL_SCOPE);
    $page()->assertSee('Permission needed')->assertSee('Reconnect')->assertSee('scope=youtube');

    // Pausing does not hide the problem: Resume could not import without the permission.
    Integration::where('provider', 'youtube')->update(['phase' => Integration::PHASE_PAUSED]);
    $page()->assertSee('Permission needed')->assertDontSee('Resume</', false);

    $token->fresh()->update(['granted_scopes' => [GMAIL_SCOPE, YOUTUBE_SCOPE]]);
    $page()->assertDontSee('Permission needed')->assertSee('Paused');

    Integration::where('provider', 'youtube')->update(['phase' => Integration::PHASE_DONE]);
    $page()->assertDontSee('Permission needed')->assertDontSee('Reconnect');
});

it('does not warn about tokens saved before scopes were recorded', function () {
    integrationFor($this->user, 'youtube', Integration::PHASE_DONE);
    GoogleToken::factory()->create(['user_id' => $this->user->id, 'granted_scopes' => null]);

    Volt::test('integrations.google-viewer', ['embedded' => true])->assertDontSee('Permission needed');
});

it('tells people in the pause dialog what happens after 30 days', function () {
    integrationFor($this->user, 'youtube', Integration::PHASE_DONE);

    Volt::test('integrations.google-viewer', ['embedded' => true])->assertSee('After 30 days, channel icons and descriptions are cleared');
});

it('says when icons will be cleared while paused, that they were cleared, and nothing once resumed', function () {
    $this->travelTo('2026-12-14 10:00:00');
    $integration = integrationFor($this->user, 'youtube', Integration::PHASE_DONE);
    $channel = Source::factory()->create([
        'origin' => SourceOrigin::YouTube,
        'source_icon' => '/source-icons/1.jpg',
        'description' => 'About',
        'youtube_refreshed_at' => now(),
    ]);
    UserSourceSetting::factory()->create(['user_id' => $this->user->id, 'source_id' => $channel->id]);
    $page = fn () => Volt::test('integrations.google-viewer', ['embedded' => true]);

    $page()->assertDontSee('will be cleared on')->assertDontSee('were cleared after');

    $integration->update(['phase' => Integration::PHASE_PAUSED]);
    $page()->assertSee('will be cleared on January 14 unless you resume.');

    // The promised day is the day the cleanup really happens.
    $this->travelTo('2027-01-13 05:00:00');
    $this->artisan('youtube:prune-stale-channels');
    $page()->assertSee('will be cleared on January 14 unless you resume.');
    $this->travelTo('2027-01-14 05:00:00');
    $this->artisan('youtube:prune-stale-channels');
    $page()->assertDontSee('will be cleared on')->assertSee('were cleared after 30 days. They come back when you resume.');

    $channel->refresh()->update(['source_icon' => '/source-icons/1.jpg', 'youtube_refreshed_at' => now()]);
    $integration->update(['phase' => Integration::PHASE_DONE]);
    $page()->assertDontSee('will be cleared on')->assertDontSee('were cleared after');
});

it('shows no cleanup note when the channels were removed on pause', function () {
    integrationFor($this->user, 'youtube', Integration::PHASE_PAUSED);

    Volt::test('integrations.google-viewer', ['embedded' => true])
        ->assertDontSee('will be cleared on')->assertDontSee('were cleared after');
});

it('lets people remove their channels after pausing, through a confirmation', function () {
    $integration = integrationFor($this->user, 'youtube', Integration::PHASE_DONE);
    $channel = Source::factory()->create(['origin' => SourceOrigin::YouTube, 'youtube_refreshed_at' => now(), 'description' => 'About']);
    $other = User::factory()->create();
    foreach ([$this->user, $other] as $subscriber) {
        UserSourceSetting::factory()->create(['user_id' => $subscriber->id, 'source_id' => $channel->id]);
    }
    $page = fn () => Volt::test('integrations.google-viewer', ['embedded' => true]);

    $page()->assertDontSee('Remove all channels');

    $this->post(route('integration.pause', ['provider' => 'youtube']), ['mode' => 'pause']);
    $page()->assertSee('Remove all channels')->assertSee('Remove all YouTube channels?');
    expect(UserSourceSetting::where('user_id', $this->user->id)->count())->toBe(1);

    Log::spy();
    $this->post(route('integration.pause', ['provider' => 'youtube']), ['mode' => 'remove'])->assertRedirect();
    Log::shouldNotHaveReceived('error');

    expect($integration->refresh()->phase)->toBe(Integration::PHASE_PAUSED)
        ->and(UserSourceSetting::withTrashed()->where('user_id', $this->user->id)->count())->toBe(0)
        ->and(UserSourceSetting::where('user_id', $other->id)->count())->toBe(1);
    $page()->assertDontSee('Remove all channels')->assertSee('Resume');
});
