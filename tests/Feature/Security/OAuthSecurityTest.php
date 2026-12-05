<?php

use App\Models\User;
use App\Services\AuthorizationService;
use Mockery\MockInterface;

beforeEach(function () {
    $this->user = User::factory()->create();
});

it('stores oauth_state in session on redirect', function () {
    // Mock AuthorizationService to prevent real Google API calls
    $this->mock(AuthorizationService::class, function (MockInterface $mock) {
        $mock->shouldReceive('getClient->setIncludeGrantedScopes')->byDefault();
        $mock->shouldReceive('getClient->setState')->byDefault();
        $mock->shouldReceive('getAuthorizationUrl')->andReturn('https://accounts.google.com/o/oauth2/v2/auth');
    });

    $response = $this->actingAs($this->user)->get('/google/connect');

    // oauth_state is always written; oauth_code_verifier depends on PKCE implementation
    $response->assertSessionHas('oauth_state');
});

it('clears oauth session data after scope rejection (replay attack prevention)', function () {
    session([
        'oauth_state' => 'valid_state',
        'oauth_code_verifier' => 'valid_verifier',
        'requested_scope_type' => 'basic',
    ]);

    // Callback with an unauthorized scope — controller rejects & clears session
    $response = $this->actingAs($this->user)->get(
        '/google/callback?state=valid_state&code=valid_code&scope=https://www.googleapis.com/auth/gmail.send'
    );

    // Session state keys must be cleared even on rejection to prevent replay
    $response->assertSessionMissing('oauth_state');
});

it('rejects callback with unauthorized scopes', function () {
    session(['oauth_state' => 'valid_state']);

    $response = $this->actingAs($this->user)->get('/google/callback?state=valid_state&code=valid_code&scope=https://www.googleapis.com/auth/gmail.send');

    $response->assertRedirect(route('updates.index'));
    $response->assertSessionHasErrors(['message']);
});

it('rejects callback without gmail.readonly scope', function () {
    session(['oauth_state' => 'valid_state']);

    // Missing gmail.readonly scope
    $response = $this->actingAs($this->user)->get('/google/callback?state=valid_state&code=valid_code&scope=https://www.googleapis.com/auth/userinfo.profile');

    $response->assertRedirect(route('updates.index'));
    $response->assertSessionHasErrors(['message']);
});
