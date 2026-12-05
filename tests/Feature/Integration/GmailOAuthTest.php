<?php

use App\Models\GoogleToken;
use App\Models\Integration;
use App\Models\User;
use App\Services\AuthorizationService;
use Illuminate\Support\Facades\Mail;
use Mockery\MockInterface;

beforeEach(function () {
    $this->user = User::factory()->create();

    // Mock AuthorizationService
    $this->authServiceMock = $this->mock(AuthorizationService::class, function (MockInterface $mock) {
        $mock->shouldReceive('getClient->setIncludeGrantedScopes')->byDefault();
        $mock->shouldReceive('getClient->setState')->byDefault();
        $mock->shouldReceive('getClient->setCodeVerifier')->byDefault();
        $mock->shouldReceive('getAuthorizationUrl')->andReturn('https://accounts.google.com/o/oauth2/v2/auth')->byDefault();
    });
});

it('redirects to Google auth URL on GET /google/connect', function () {
    $response = $this->actingAs($this->user)->get('/google/connect');

    $response->assertRedirect('https://accounts.google.com/o/oauth2/v2/auth');
    $response->assertSessionHas('oauth_state');
});

it('rejects open redirects for malicious redirect_to parameters', function () {
    $response = $this->actingAs($this->user)->get('/google/connect?redirect_to=//evil.com');

    $response->assertSessionMissing('oauth_redirect_back');
});

it('redirects with error when callback state mismatches', function () {
    session(['oauth_state' => 'valid_state']);

    $response = $this->actingAs($this->user)->get('/google/callback?state=invalid_state&code=valid_code');

    $response->assertRedirect(route('settings.index', ['page' => 'integrations']))
        ->assertSessionHasErrors(['message']);
});

it('redirects with error when callback state is empty', function () {
    session(['oauth_state' => 'valid_state']);

    $response = $this->actingAs($this->user)->get('/google/callback?code=valid_code');

    $response->assertRedirect(route('settings.index', ['page' => 'integrations']))
        ->assertSessionHasErrors(['message']);
});

it('disconnects google account and revokes integrations', function () {
    $this->authServiceMock->shouldReceive('revokeToken')->with($this->user->id)->once();

    Integration::forceCreate([
        'user_id' => $this->user->id,
        'provider' => 'gmail',
        'phase' => Integration::PHASE_DONE,
    ]);

    $response = $this->actingAs($this->user)->post('/google/disconnect');

    $response->assertRedirect(route('updates.index'))
        ->assertSessionHas('success');

    // Assert all integrations are revoked
    $integration = Integration::where('user_id', $this->user->id)->first();
    expect($integration->phase)->toBe(Integration::PHASE_REVOKED);
});

it('allows reconnecting after full disconnect via revoked state', function () {
    Integration::forceCreate([
        'user_id' => $this->user->id,
        'provider' => 'gmail',
        'phase' => Integration::PHASE_DONE,
    ]);
    Integration::revokeAllForUser($this->user->id);

    $integration = Integration::where('user_id', $this->user->id)->where('provider', 'gmail')->first();
    expect($integration->phase)->toBe(Integration::PHASE_REVOKED);

    session([
        'oauth_state' => 'valid_state',
        'requested_scope_type' => 'basic',
    ]);

    $tokenMock = \App\Models\GoogleToken::factory()->create([
        'user_id' => $this->user->id,
        'google_email' => 'reconnect@example.com',
    ]);

    $this->authServiceMock->shouldReceive('fetchAndStoreTokens')
        ->with('valid_code', $this->user->id)
        ->andReturn($tokenMock);

    Illuminate\Support\Facades\Mail::fake();

    $response = $this->actingAs($this->user)->get(
        '/google/callback?state=valid_state&code=valid_code&scope=https://www.googleapis.com/auth/gmail.readonly'
    );

    $response->assertRedirect(route('integrations.gmail'));

    $integration = Integration::where('user_id', $this->user->id)->where('provider', 'gmail')->first();
    expect($integration->phase)->toBe(Integration::PHASE_PENDING);
});

it('allows reconnecting from failed state', function () {
    Integration::forceCreate([
        'user_id' => $this->user->id,
        'provider' => 'gmail',
        'phase' => Integration::PHASE_FAILED,
        'message' => 'Previous failure',
    ]);

    session([
        'oauth_state' => 'valid_state',
        'requested_scope_type' => 'basic',
    ]);

    $tokenMock = \App\Models\GoogleToken::factory()->create([
        'user_id' => $this->user->id,
        'google_email' => 'retry@example.com',
    ]);

    $this->authServiceMock->shouldReceive('fetchAndStoreTokens')
        ->andReturn($tokenMock);

    Illuminate\Support\Facades\Mail::fake();

    $response = $this->actingAs($this->user)->get(
        '/google/callback?state=valid_state&code=valid_code&scope=https://www.googleapis.com/auth/gmail.readonly'
    );

    $integration = Integration::where('user_id', $this->user->id)->where('provider', 'gmail')->first();
    expect($integration->phase)->toBe(Integration::PHASE_PENDING);
});

it('marks the welcome and sync failure alerts as read once Gmail is connected', function () {
    $notifications = app(\App\Services\NotificationService::class);
    $welcome = $notifications->notify(
        userId: $this->user->id,
        type: 'auth.welcome',
        message: 'Welcome to Neuplace... Connect your Gmail to get started',
        dedupKey: 'welcome_notification',
        displayMode: 'alert'
    );
    $syncFailed = $notifications->notify(
        userId: $this->user->id,
        type: 'integration.gmail.sync.failed',
        message: 'Gmail Sync Failed',
        displayMode: 'alert'
    );
    $other = $notifications->notify(
        userId: $this->user->id,
        type: 'system.test',
        message: 'Unrelated alert',
        displayMode: 'alert'
    );

    session([
        'oauth_state' => 'valid_state',
        'requested_scope_type' => 'basic',
    ]);

    $token = GoogleToken::factory()->create(['user_id' => $this->user->id]);
    $this->authServiceMock->shouldReceive('fetchAndStoreTokens')->andReturn($token);
    Mail::fake();

    $this->actingAs($this->user)->get(
        '/google/callback?state=valid_state&code=valid_code&scope=https://www.googleapis.com/auth/gmail.readonly'
    )->assertRedirect(route('integrations.gmail'));

    expect($welcome->fresh()->read_at)->not->toBeNull()
        ->and($syncFailed->fresh()->read_at)->not->toBeNull()
        ->and($other->fresh()->read_at)->toBeNull();
});

it('requests only gmail.readonly, even when a full scope is asked for', function (string $query) {
    $this->authServiceMock->shouldReceive('getAuthorizationUrl')
        ->andReturnUsing(fn (?array $scopes = null) => 'https://accounts.google.com/o/oauth2/v2/auth?scope='.urlencode(implode(' ', $scopes ?? [])));

    $response = $this->actingAs($this->user)->get('/google/connect'.$query);

    $location = urldecode($response->headers->get('Location'));
    expect($location)->toContain('https://www.googleapis.com/auth/gmail.readonly')
        ->not->toContain('gmail.modify');
})->with(['full scope requested' => '?scope=full', 'no scope' => '']);
