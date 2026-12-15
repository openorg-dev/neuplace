<?php

use App\Events\MediaPlayRequested;
use App\Models\User;
use Illuminate\Support\Facades\Broadcast;
use Illuminate\Support\Facades\Event;

// The feature is shelved and off by default; these tests keep it working for its return.
beforeEach(fn () => config(['neuplace.media_screen' => true]));

it('is hidden everywhere while it is switched off', function () {
    expect((require config_path('neuplace.php'))['media_screen'])->toBeFalse();
    config(['neuplace.media_screen' => false]);
    Event::fake([MediaPlayRequested::class]);
    $this->actingAs(User::factory()->create());

    $this->get('/media')->assertNotFound();
    $this->post('/media/play', ['video_id' => 'dQw4w9WgXcQ', 'request_id' => 'request-1234'])->assertNotFound();
    Event::assertNotDispatched(MediaPlayRequested::class);

    $this->get(route('settings.viewer', ['page' => 'media-screen']))
        ->assertOk()
        ->assertDontSee('Media screen')
        ->assertDontSee('Send videos to media screen')
        ->assertSee("active: 'profile'", false)
        ->assertSee('Keyboard shortcuts');

    $this->get('/settings/media-screen')
        ->assertOk()
        ->assertDontSee('>Media screen<', false)
        ->assertSee('<meta name="media-screen" content="0">', false);
});

it('shows the media screen to a user on trial', function () {
    $this->actingAs(User::factory()->create())
        ->get('/media')
        ->assertOk()
        ->assertSee('Media screen');
});

it('broadcasts a valid video id to the user channel', function () {
    Event::fake([MediaPlayRequested::class]);
    $user = User::factory()->create();

    $this->actingAs($user)
        ->postJson('/media/play', [
            'video_id' => 'dQw4w9WgXcQ',
            'request_id' => 'req-12345678',
        ])
        ->assertNoContent();

    Event::assertDispatched(MediaPlayRequested::class, function (MediaPlayRequested $event) use ($user) {
        return $event->userId === $user->id
            && $event->videoId === 'dQw4w9WgXcQ'
            && $event->requestId === 'req-12345678'
            && $event->broadcastOn()[0]->name === 'private-user.'.$user->id
            && $event->broadcastAs() === 'media.play'
            && $event->broadcastWith() === [
                'videoId' => 'dQw4w9WgXcQ',
                'requestId' => 'req-12345678',
            ];
    });
});

it('rejects anything that is not an 11 character video id', function (string $videoId) {
    Event::fake([MediaPlayRequested::class]);

    $this->actingAs(User::factory()->create())
        ->postJson('/media/play', [
            'video_id' => $videoId,
            'request_id' => 'req-12345678',
        ])
        ->assertUnprocessable();

    Event::assertNotDispatched(MediaPlayRequested::class);
})->with([
    'url' => 'https://evil.example/x',
    'too short' => 'abc',
    'too long' => 'dQw4w9WgXcQx',
    'bad chars' => 'dQw4w9WgX"Q',
    'script' => '<script>a()',
]);

it('rejects a missing or invalid request_id', function (?string $requestId) {
    Event::fake([MediaPlayRequested::class]);

    $payload = ['video_id' => 'dQw4w9WgXcQ'];
    if ($requestId !== null) {
        $payload['request_id'] = $requestId;
    }

    $this->actingAs(User::factory()->create())
        ->postJson('/media/play', $payload)
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['request_id']);

    Event::assertNotDispatched(MediaPlayRequested::class);
})->with([
    'missing' => null,
    'too short' => 'short',
    'too long' => str_repeat('a', 65),
    'invalid chars' => 'invalid_chars!',
    'whitespace' => 'invalid id',
]);

it('requires authentication', function () {
    $this->postJson('/media/play', [
        'video_id' => 'dQw4w9WgXcQ',
        'request_id' => 'req-12345678',
    ])->assertUnauthorized();
    $this->get('/media')->assertRedirect('/login');
});

it('redirects guest to login and stores media screen as intended url', function () {
    $this->get('/media')
        ->assertRedirect('/login');

    expect(session('url.intended'))->toBe(route('media.screen'));
});

it('allows the youtube-nocookie player in the CSP frame-src', function () {
    config(['csp.enabled' => true, 'csp.enabled_while_hot_reloading' => true]);

    $csp = $this->actingAs(User::factory()->create())->get('/media')->headers->get('Content-Security-Policy');

    expect($csp)->toMatch('/frame-src[^;]*https:\/\/www\.youtube-nocookie\.com/');
});

it('shows the media screen settings for a trial user', function () {
    $this->actingAs(User::factory()->create())
        ->get(route('settings.viewer'))
        ->assertOk()
        ->assertSee('Send videos to media screen')
        ->assertSee('Open media screen')
        ->assertDontSee('Pro Feature');
});

it('authorizes user.{id} broadcast channel only for its owner', function () {
    config([
        'broadcasting.default' => 'reverb',
        'broadcasting.connections.reverb.key' => 'test-key',
        'broadcasting.connections.reverb.secret' => 'test-secret',
        'broadcasting.connections.reverb.app_id' => 'test-app',
    ]);
    Broadcast::purge('reverb');
    require base_path('routes/channels.php');

    $user = User::factory()->create();
    $other = User::factory()->create();

    // Owner succeeds
    $this->actingAs($user)->post('/broadcasting/auth', [
        'socket_id' => '1234.5678',
        'channel_name' => "private-user.{$user->id}",
    ])->assertOk();

    // Another user is rejected
    $this->actingAs($user)->post('/broadcasting/auth', [
        'socket_id' => '1234.5678',
        'channel_name' => "private-user.{$other->id}",
    ])->assertForbidden();

    // Malformed '12x' is rejected
    $this->actingAs($user)->post('/broadcasting/auth', [
        'socket_id' => '1234.5678',
        'channel_name' => 'private-user.12x',
    ])->assertForbidden();
});

it('renders media-screen meta tag in app layout based on entitlement', function () {
    $trialUser = User::factory()->create();
    $this->actingAs($trialUser)
        ->get(route('updates.index'))
        ->assertOk()
        ->assertSee('<meta name="media-screen" content="1">', false);
});

it('renders the media screen pill outside the viewer layer loop without layer conditions', function () {
    $html = $this->actingAs(User::factory()->create())
        ->get(route('updates.index'))
        ->assertOk()
        ->getContent();

    $pillCondition = 'x-show="$store.mediaScreen.available && $store.mediaScreen.enabled && $store.mediaScreen.screenChecked"';

    expect($html)
        ->toContain($pillCondition)
        ->and(substr_count($html, $pillCondition))->toBe(1)
        ->and($html)->not->toContain('$store.mediaScreen.videoItems[layer.publicId] === true');
});
