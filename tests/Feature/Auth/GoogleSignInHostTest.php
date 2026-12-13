<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    config([
        'services.google.client_id' => 'fake-client-id',
        'services.google.client_secret' => 'fake-client-secret',
        'services.google.redirect' => 'http://localhost:8000/auth/google/callback',
    ]);
});

it('moves sign-in to the callback host first, then sends the user to Google', function () {
    $first = $this->get('http://127.0.0.1:8000/auth/google/redirect')
        ->assertRedirect('http://localhost:8000/auth/google/redirect?host_checked=1');

    $second = $this->get($first->headers->get('Location'))->assertRedirect();

    expect($second->headers->get('Location'))
        ->toStartWith('https://accounts.google.com/')
        ->toContain(urlencode('http://localhost:8000/auth/google/callback'));
});

it('goes straight to Google when the host already matches, whatever the port', function (string $url) {
    $response = $this->get($url)->assertRedirect();

    expect($response->headers->get('Location'))->toStartWith('https://accounts.google.com/');
})->with([
    'same address' => 'http://localhost:8000/auth/google/redirect',
    'proxy on another port' => 'http://localhost/auth/google/redirect',
]);

it('does not loop when a proxy hides the original host', function () {
    $response = $this->get('http://app:8080/auth/google/redirect?host_checked=1')->assertRedirect();

    expect($response->headers->get('Location'))->toStartWith('https://accounts.google.com/');
});

it('goes straight to Google when the callback address has no host', function () {
    config(['services.google.redirect' => '/auth/google/callback']);

    $response = $this->get('http://127.0.0.1:8000/auth/google/redirect')->assertRedirect();

    expect($response->headers->get('Location'))->toStartWith('https://accounts.google.com/');
});
